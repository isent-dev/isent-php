<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Attachment;
use Isent\Internal\Body;
use Isent\Model\Collection;
use Isent\Model\Email;
use Isent\Model\EmailDetail;
use Isent\Model\SandboxEmail;
use Isent\Model\SendBatchResponse;
use Isent\Model\SendEmailResponse;
use Psr\Http\Message\StreamInterface;

/**
 * Send and inspect emails.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 *
 * @phpstan-type SendEmailParams array{
 *     from?: string,
 *     to: string|list<string>,
 *     cc?: string|list<string>,
 *     bcc?: string|list<string>,
 *     reply_to?: string|list<string>,
 *     subject?: string,
 *     html?: string,
 *     text?: string,
 *     tags?: list<array{name: string, value: string}>,
 *     headers?: array<string, string>,
 *     attachments?: list<Attachment|array{filename?: string, content?: string|resource|StreamInterface, content_type?: string, content_id?: string, path?: string, url?: string}>,
 *     scheduled_at?: string|\DateTimeInterface,
 *     template?: array{id: string, variables?: array<string, string|int|float|bool|null>},
 * }
 * @phpstan-type BatchEmailParams array{
 *     from?: string,
 *     to: string|list<string>,
 *     cc?: string|list<string>,
 *     bcc?: string|list<string>,
 *     reply_to?: string|list<string>,
 *     subject?: string,
 *     html?: string,
 *     text?: string,
 *     tags?: list<array{name: string, value: string}>,
 *     headers?: array<string, string>,
 *     template?: array{id: string, variables?: array<string, string|int|float|bool|null>},
 * }
 * @phpstan-type ListEmailsParams array{limit?: int, after?: string}
 */
final class Emails extends ApiResource
{
    /** The values of a send that are JSON objects. */
    private const OBJECTS = ['headers', 'template', 'template.variables', 'tags.*', 'attachments.*'];

    /** The recipient fields, always sent as lists. */
    private const RECIPIENTS = ['to', 'cc', 'bcc', 'reply_to'];

    /**
     * Sends one email now, or at `scheduled_at` (ISO 8601, "in 1 hour", or a DateTimeInterface). `to`, `cc`, `bcc` and
     * `reply_to` take one address or a list; one address is sent as a list of one. An Idempotency-Key is generated for
     * you (pass `idempotency_key` in the options to choose it), so the request is retried safely. Attachments may be
     * Attachment objects, or arrays with base64 `content`, a `path` or a `url`. `POST /emails`
     *
     * @param SendEmailParams $params
     * @param RequestOptions $options
     */
    public function send(array $params, array $options = []): SendEmailResponse
    {
        $body = Body::prepare(Attachment::encodeAll(self::recipients($params), $this->http, $this->timeout($options)), self::OBJECTS);

        return $this->model(SendEmailResponse::class, 'POST', '/emails', [], $body, true, $options);
    }

    /**
     * Simulates an email and returns its preview and sample event without delivering it. Include html or text.
     * `POST /sandbox/emails`
     *
     * @param array{
     *     from: string,
     *     to: string|list<string>,
     *     subject: string,
     *     event: 'email.delivered'|'email.bounced'|'email.complained'|'email.received',
     *     html?: string,
     *     text?: string,
     *     variables?: array<string, string>,
     * } $params
     * @param RequestOptions $options
     */
    public function simulate(array $params, array $options = []): SandboxEmail
    {
        $body = Body::prepare(self::recipients($params), ['variables']);

        return $this->model(SandboxEmail::class, 'POST', '/sandbox/emails', [], $body, false, $options);
    }

    /**
     * Sends 1 to 100 emails in one request, validated together. Idempotent, like send(). A batch takes no attachments
     * and no `scheduled_at` (the API refuses them): an email with either throws an InvalidArgumentException and
     * nothing is sent. `POST /emails/batch`
     *
     * @param list<BatchEmailParams> $emails
     * @param RequestOptions $options
     */
    public function batch(array $emails, array $options = []): SendBatchResponse
    {
        array_walk($emails, self::refuseInBatch(...));
        $body = Body::prepare(array_map(self::recipients(...), $emails), ['*', ...array_map(static fn(string $path): string => '*.' . $path, self::OBJECTS)], false);

        return $this->model(SendBatchResponse::class, 'POST', '/emails/batch', [], $body, true, $options);
    }

    /**
     * One page of sent emails, newest first, without their content. `GET /emails`
     *
     * @param ListEmailsParams $params
     * @param RequestOptions $options
     *
     * @return Collection<Email>
     */
    public function list(array $params = [], array $options = []): Collection
    {
        return $this->collection(Email::class, 'GET', '/emails', $params, null, $options);
    }

    /**
     * Every sent email from `after` on, fetching pages as you iterate.
     *
     * @param ListEmailsParams $params
     * @param RequestOptions $options
     *
     * @return \Generator<int, Email, mixed, void>
     */
    public function iterate(array $params = [], array $options = []): \Generator
    {
        return $this->paginate(Email::class, '/emails', $params, $options);
    }

    /**
     * An email with its content and delivery events. `GET /emails/{id}`
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): EmailDetail
    {
        return $this->model(EmailDetail::class, 'GET', self::path('/emails/%s', $id), [], null, false, $options);
    }

    /**
     * Reschedules a scheduled email. `PATCH /emails/{id}`
     *
     * @param array{scheduled_at: string|\DateTimeInterface} $params
     * @param RequestOptions $options
     */
    public function update(string $id, array $params, array $options = []): Email
    {
        return $this->model(Email::class, 'PATCH', self::path('/emails/%s', $id), [], Body::prepare($params), false, $options);
    }

    /**
     * Cancels a scheduled email. `POST /emails/{id}/cancel`
     *
     * @param RequestOptions $options
     */
    public function cancel(string $id, array $options = []): Email
    {
        return $this->model(Email::class, 'POST', self::path('/emails/%s/cancel', $id), [], null, false, $options);
    }

    /**
     * Throws for what a batch cannot take: attachments and scheduling.
     *
     * @param array<array-key, mixed> $email
     */
    private static function refuseInBatch(array $email, int $index): void
    {
        foreach (['attachments', 'scheduled_at'] as $field) {
            if (($email[$field] ?? null) !== null && $email[$field] !== []) {
                throw new \InvalidArgumentException(\sprintf('Email %d: %s is not supported in a batch; send that email with send().', $index, $field));
            }
        }
    }

    /**
     * The email with each recipient field (`to`, `cc`, `bcc`, `reply_to`) as a list, also for one address.
     *
     * @param array<array-key, mixed> $email
     *
     * @return array<array-key, mixed>
     */
    private static function recipients(array $email): array
    {
        foreach (self::RECIPIENTS as $field) {
            if (\is_string($email[$field] ?? null)) {
                $email[$field] = [$email[$field]];
            }
        }

        return $email;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function timeout(array $options): float
    {
        return \Isent\Internal\Http::options($options)['timeout'] ?? $this->http->timeout;
    }
}
