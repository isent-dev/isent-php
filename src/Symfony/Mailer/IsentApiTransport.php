<?php

declare(strict_types=1);

namespace Isent\Symfony\Mailer;

use Isent\Client;
use Isent\Exception\IsentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\HeaderInterface;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * A Symfony Mailer transport that sends through the isent API (`isent+api://KEY@default`), also used by Laravel's
 * `isent` mailer. Each message is one `emails.send` call, with an automatic Idempotency-Key and safe retries.
 *
 * The envelope decides who receives the message, as with SMTP: only its recipients get it. Each one keeps its
 * field when the message lists it in To, Cc or Bcc. A recipient the message does not list (one added by an envelope
 * listener, such as a sandbox address) goes to `to`, as in Symfony's own API transports. Addresses in the headers
 * but not in the envelope are left out. The API needs a `to`: when no recipient is left there, the Cc recipients
 * move to `to`, or else the first Bcc recipient does (the others stay hidden). `from` is the envelope's sender, as in
 * Symfony's API transports, with the From header's display name when the address is the same.
 *
 * Mapping otherwise: Reply-To, Subject, the text and HTML bodies, attachments (including explicit inline
 * Content-IDs), other headers as custom headers, and Symfony's MetadataHeader (`key: value`) and TagHeader (`name`,
 * sent with the value "true") as isent tags. The API's email id becomes the SentMessage's message id.
 */
final class IsentApiTransport extends AbstractTransport
{
    /** Headers the API sets itself or from the fields it takes, not as custom headers. */
    private const RESERVED_HEADERS = [
        'from',
        'sender',
        'to',
        'cc',
        'bcc',
        'reply-to',
        'subject',
        'date',
        'message-id',
        'content-type',
        'content-transfer-encoding',
        'mime-version',
        'return-path',
        'dkim-signature',
    ];

    /** Header families reserved by prefix (RFC 5322 resent fields and transport headers). */
    private const RESERVED_HEADER_PREFIXES = ['resent-', 'x-ses-'];

    public function __construct(
        private readonly Client $client,
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null,
        private readonly string $host = 'default',
    ) {
        parent::__construct($dispatcher, $logger);
    }

    public function __toString(): string
    {
        return 'isent+api://' . $this->host;
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (!$original instanceof Message) {
            throw new TransportException(\sprintf('The isent transport sends Email messages, not %s.', get_debug_type($original)));
        }
        $email = MessageConverter::toEmail($original);
        try {
            $response = $this->client->emails->send($this->payload($email, $message->getEnvelope()));
        } catch (IsentException $error) {
            throw new TransportException(\sprintf('Unable to send an email through isent: %s (%s).', $error->getMessage(), $error->getName()), 0, $error);
        }
        $message->setMessageId($response->id);
    }

    /**
     * The emails.send parameters for a message.
     *
     * @return array{from: string, to: list<string>, cc?: list<string>, bcc?: list<string>, reply_to?: list<string>, subject?: string, html?: string, text?: string, tags?: list<array{name: string, value: string}>, headers?: array<string, string>, attachments?: list<array{filename: string, content: string, content_type: string, content_id?: string}>}
     */
    public function payload(Email $email, Envelope $envelope): array
    {
        $from = $envelope->getSender();
        foreach ($email->getFrom() as $author) {
            if (self::key($author) === self::key($from)) {
                $from = $author;
                break;
            }
        }

        // Only the envelope's recipients receive the message; each keeps its field from the headers.
        $recipients = [];
        foreach ($envelope->getRecipients() as $address) {
            $recipients[self::key($address)] ??= $address;
        }
        $to = self::take($recipients, $email->getTo());
        $cc = self::take($recipients, $email->getCc());
        $bcc = self::take($recipients, $email->getBcc());
        $to = [...$to, ...array_values($recipients)];
        if ($to === [] && $cc !== []) {
            [$to, $cc] = [$cc, []];
        } elseif ($to === [] && $bcc !== []) {
            $to = [array_shift($bcc)];
        }

        $payload = ['from' => $from->toString(), 'to' => self::addresses($to)];
        if ($cc !== []) {
            $payload['cc'] = self::addresses($cc);
        }
        if ($bcc !== []) {
            $payload['bcc'] = self::addresses($bcc);
        }
        if ($email->getReplyTo() !== []) {
            $payload['reply_to'] = self::addresses($email->getReplyTo());
        }
        $subject = $email->getSubject();
        if ($subject !== null) {
            $payload['subject'] = $subject;
        }
        $html = self::body($email->getHtmlBody());
        if ($html !== null) {
            $payload['html'] = $html;
        }
        $text = self::body($email->getTextBody());
        if ($text !== null) {
            $payload['text'] = $text;
        }

        $tags = [];
        $headers = [];
        foreach ($email->getHeaders()->all() as $header) {
            if (!$header instanceof HeaderInterface) {
                continue;
            }
            if ($header instanceof MetadataHeader) {
                $tags[] = ['name' => $header->getKey(), 'value' => $header->getValue()];
            } elseif ($header instanceof TagHeader) {
                $tags[] = ['name' => $header->getValue(), 'value' => 'true'];
            } elseif (!self::isReservedHeader($header->getName())) {
                $headers[$header->getName()] = $header->getBodyAsString();
            }
        }
        if ($tags !== []) {
            $payload['tags'] = $tags;
        }
        if ($headers !== []) {
            $payload['headers'] = $headers;
        }

        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $attachment = [
                'filename' => $part->getFilename() ?? 'attachment',
                'content' => base64_encode($part->getBody()),
                'content_type' => $part->getContentType(),
            ];
            // getContentId() would generate a new ID when none was set.
            if ($part->getDisposition() === 'inline' && $part->hasContentId()) {
                $attachment['content_id'] = $part->getContentId();
            }
            $attachments[] = $attachment;
        }
        if ($attachments !== []) {
            $payload['attachments'] = $attachments;
        }

        return $payload;
    }

    private static function isReservedHeader(string $name): bool
    {
        $lower = strtolower($name);
        if (\in_array($lower, self::RESERVED_HEADERS, true)) {
            return true;
        }
        foreach (self::RESERVED_HEADER_PREFIXES as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private static function key(Address $address): string
    {
        return strtolower($address->getAddress());
    }

    /**
     * The header addresses that are still among $recipients, removed from them as they are taken.
     *
     * @param array<string, Address> $recipients
     * @param array<Address> $addresses
     *
     * @return list<Address>
     */
    private static function take(array &$recipients, array $addresses): array
    {
        $taken = [];
        foreach ($addresses as $address) {
            $key = self::key($address);
            if (isset($recipients[$key])) {
                $taken[] = $address;
                unset($recipients[$key]);
            }
        }

        return $taken;
    }

    /**
     * @param list<Address>|array<Address> $addresses
     *
     * @return list<string>
     */
    private static function addresses(array $addresses): array
    {
        return array_values(array_map(static fn(Address $address): string => $address->toString(), $addresses));
    }

    /**
     * @param resource|string|null $body
     */
    private static function body(mixed $body): ?string
    {
        if (\is_resource($body)) {
            if (stream_get_meta_data($body)['seekable']) {
                rewind($body);
            }
            $body = stream_get_contents($body);
        }

        return \is_string($body) ? $body : null;
    }
}
