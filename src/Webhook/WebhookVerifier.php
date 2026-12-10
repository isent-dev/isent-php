<?php

declare(strict_types=1);

namespace Isent\Webhook;

use Isent\Exception\WebhookVerificationException;
use Isent\Internal\Json;
use Isent\Webhook\Event\WebhookEvent;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Verifies webhook requests (Standard Webhooks) and returns their typed events.
 *
 *     $verifier = new WebhookVerifier(getenv('ISENT_WEBHOOK_SECRET'));
 *     $event = $verifier->verify($rawBody, $headers); // throws WebhookVerificationException
 *
 * The signature is `v1,` + base64 HMAC-SHA256 of `{webhook-id}.{webhook-timestamp}.{body}`, keyed with the base64
 * part of the `whsec_` secret; several space-separated signatures may be sent (during a secret rotation). The
 * timestamp must be within the tolerance (300 s by default) of now, either way.
 */
final class WebhookVerifier
{
    private readonly string $key;

    /**
     * @param string $secret The endpoint's signing secret, `whsec_...`.
     * @param int $tolerance Seconds the timestamp may differ from now.
     *
     * @throws WebhookVerificationException `invalid_secret` when the secret is not a whsec_ secret.
     */
    public function __construct(
        #[\SensitiveParameter]
        string $secret,
        private readonly int $tolerance = 300,
    ) {
        $raw = str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret;
        $key = base64_decode($raw, true);
        if ($key === false || $key === '') {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_SECRET, 'The signing secret is not a whsec_ secret (base64 after the prefix).');
        }
        $this->key = $key;
    }

    /**
     * Verifies a request and returns its event.
     *
     * @param string $payload The raw request body, exactly as received: do not decode and re-encode it.
     * @param array<array-key, string|list<string>|null> $headers The request headers, any letter case: `getallheaders()`,
     *                                                         Laravel's or Symfony's `$request->headers->all()`, or a plain array.
     * @param int|null $now The current Unix time; default time().
     *
     * @throws WebhookVerificationException
     */
    public function verify(string $payload, array $headers, ?int $now = null): WebhookEvent
    {
        $ids = self::headerValues($headers, 'webhook-id');
        $timestamps = self::headerValues($headers, 'webhook-timestamp');
        $signature = trim(implode(' ', self::headerValues($headers, 'webhook-signature')));
        if ($ids === [] || $timestamps === [] || $signature === '') {
            throw new WebhookVerificationException(WebhookVerificationException::MISSING_HEADERS, 'webhook-id, webhook-timestamp and webhook-signature are required.');
        }
        if (\count($ids) > 1) {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_SIGNATURE, 'webhook-id must not appear more than once.');
        }
        if (\count($timestamps) > 1) {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_TIMESTAMP, 'webhook-timestamp must not appear more than once.');
        }
        $id = $ids[0];
        $timestamp = $timestamps[0];
        if ($id === '' || $timestamp === '') {
            throw new WebhookVerificationException(WebhookVerificationException::MISSING_HEADERS, 'webhook-id, webhook-timestamp and webhook-signature are required.');
        }
        if (preg_match('/[,\s]/', $id) === 1) {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_SIGNATURE, 'webhook-id must not appear more than once.');
        }
        if (preg_match('/^\d+$/', $timestamp) !== 1) {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_TIMESTAMP, 'webhook-timestamp is not Unix seconds.');
        }
        $age = ($now ?? time()) - (int) $timestamp;
        if ($age > $this->tolerance) {
            throw new WebhookVerificationException(WebhookVerificationException::TIMESTAMP_TOO_OLD, \sprintf('The webhook is %d s old; the tolerance is %d s.', $age, $this->tolerance));
        }
        if (-$age > $this->tolerance) {
            throw new WebhookVerificationException(WebhookVerificationException::TIMESTAMP_TOO_NEW, \sprintf('The webhook is %d s in the future; the tolerance is %d s.', -$age, $this->tolerance));
        }

        $expected = $this->hmac($id, $timestamp, $payload);
        $normalizedSignature = preg_replace('/([A-Za-z0-9]+,[^\s,]+)\s*,\s*(?=[A-Za-z0-9]+,)/', '$1 ', $signature) ?? $signature;
        $entries = preg_split('/\s+/', trim($normalizedSignature)) ?: [];
        $matched = false;
        foreach ($entries as $entry) {
            $parts = explode(',', $entry, 2);
            if (\count($parts) !== 2 || $parts[0] !== 'v1' || $parts[1] === '') {
                continue;
            }
            $candidate = base64_decode($parts[1], true);
            // hash_equals takes time that depends only on the length of the expected value.
            if ($candidate !== false && hash_equals($expected, $candidate)) {
                $matched = true;
            }
        }
        if (!$matched) {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_SIGNATURE, 'No v1 signature in webhook-signature matches the payload.');
        }

        try {
            $event = Json::fields(Json::decode($payload));
        } catch (\JsonException $error) {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_PAYLOAD, 'The payload is not JSON.', $error);
        }
        if (!\is_array($event) || !\is_string($event['type'] ?? null)) {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_PAYLOAD, 'The payload is not an event ({ type, created_at, data }).');
        }
        try {
            /** @var array<string, mixed> $event */
            return WebhookEvent::parse($event);
        } catch (\UnexpectedValueException $error) {
            throw new WebhookVerificationException(WebhookVerificationException::INVALID_PAYLOAD, 'The payload does not match its event type: ' . $error->getMessage(), $error);
        }
    }

    /**
     * Verifies a PSR-7 server request (its body and headers) and returns its event.
     *
     * @throws WebhookVerificationException
     */
    public function verifyRequest(ServerRequestInterface $request, ?int $now = null): WebhookEvent
    {
        $body = $request->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }

        return $this->verify($body->getContents(), array_map(array_values(...), $request->getHeaders()), $now);
    }

    /**
     * The `webhook-signature` value (`v1,<base64>`) for a payload: for your tests, or to sign your own events.
     */
    public function sign(string $id, int $timestamp, string $payload): string
    {
        return 'v1,' . base64_encode($this->hmac($id, (string) $timestamp, $payload));
    }

    /**
     * The headers isent sends with a payload, signed with this secret: for your tests.
     *
     * @return array{webhook-id: string, webhook-timestamp: string, webhook-signature: string}
     */
    public function headers(string $id, int $timestamp, string $payload): array
    {
        return [
            'webhook-id' => $id,
            'webhook-timestamp' => (string) $timestamp,
            'webhook-signature' => $this->sign($id, $timestamp, $payload),
        ];
    }

    /**
     * What var_dump() and print_r() show: the tolerance, never the key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['key' => '[redacted]', 'tolerance' => $this->tolerance];
    }

    private function hmac(string $id, string $timestamp, string $payload): string
    {
        return hash_hmac('sha256', $id . '.' . $timestamp . '.' . $payload, $this->key, true);
    }

    /**
     * @param array<array-key, string|list<string>|null> $headers
     *
     * @return list<string>
     */
    private static function headerValues(array $headers, string $name): array
    {
        $out = [];
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) !== $name || $value === null || $value === []) {
                continue;
            }
            if (\is_array($value)) {
                foreach ($value as $item) {
                    $out[] = (string) $item;
                }
            } else {
                $out[] = (string) $value;
            }
        }

        return $out;
    }
}
