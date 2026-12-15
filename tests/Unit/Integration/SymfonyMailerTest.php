<?php

declare(strict_types=1);

namespace Isent\Tests\Unit\Integration;

use Isent\Client;
use Isent\Symfony\Mailer\IsentApiTransport;
use Isent\Symfony\Mailer\IsentTransportFactory;
use Isent\Tests\Support\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\RawMessage;

final class SymfonyMailerTest extends TestCase
{
    private static function email(): Email
    {
        $email = (new Email())
            ->from(new Address('hello@mail.acme.com', 'Acme'))
            ->to('amira@example.com', new Address('zoe@example.com', 'Zoë'))
            ->cc('cc@example.com')
            ->bcc('bcc@example.com')
            ->replyTo('support@acme.com')
            ->subject('Welcome')
            ->text('Hi')
            ->html('<p>Hi</p>')
            ->attach('hello', 'hello.txt', 'text/plain');
        $email->getHeaders()->addTextHeader('X-Entity-Ref-ID', '42');
        $email->getHeaders()->add(new TagHeader('welcome'));
        $email->getHeaders()->add(new MetadataHeader('category', 'onboarding'));

        return $email;
    }

    public function testSendsThroughTheApi(): void
    {
        $transport = new IsentApiTransport($this->client(self::json(200, ['id' => 'em_42'])));
        $sent = $transport->send(self::email());

        self::assertNotNull($sent);
        self::assertSame('em_42', $sent->getMessageId());
        self::assertSame('https://api.test/v1/emails', (string) $this->http->last()->getUri());
        self::assertTrue($this->http->last()->hasHeader('idempotency-key'));
        self::assertSame([
            'from' => '"Acme" <hello@mail.acme.com>',
            'to' => ['amira@example.com', '"Zoë" <zoe@example.com>'],
            'cc' => ['cc@example.com'],
            'bcc' => ['bcc@example.com'],
            'reply_to' => ['support@acme.com'],
            'subject' => 'Welcome',
            'html' => '<p>Hi</p>',
            'text' => 'Hi',
            'tags' => [['name' => 'welcome', 'value' => 'true'], ['name' => 'category', 'value' => 'onboarding']],
            'headers' => ['X-Entity-Ref-ID' => '42'],
            'attachments' => [['filename' => 'hello.txt', 'content' => base64_encode('hello'), 'content_type' => 'text/plain']],
        ], $this->http->lastBody());
        self::assertSame('isent+api://default', (string) $transport);
    }

    public function testOnlyExplicitInlineContentIdsAreForwarded(): void
    {
        $transport = new IsentApiTransport($this->client());
        $inline = (new DataPart('image', 'logo.png', 'image/png'))->asInline()->setContentId('logo@example.com');
        $ordinary = (new DataPart('file', 'file.txt', 'text/plain'))->setContentId('file@example.com');
        $unnamed = (new DataPart('other', 'other.png', 'image/png'))->asInline();
        $email = self::email()
            ->html('<img src="cid:logo@example.com">')
            ->addPart($inline)
            ->addPart($ordinary)
            ->addPart($unnamed);

        $payload = $transport->payload($email, Envelope::create($email));

        self::assertSame(['logo@example.com'], array_column($payload['attachments'] ?? [], 'content_id'));
        self::assertFalse($unnamed->hasContentId());
    }

    public function testReservedHeadersAreStripped(): void
    {
        $transport = new IsentApiTransport($this->client());
        $email = (new Email())
            ->from('hello@mail.acme.com')
            ->to('amira@example.com')
            ->subject('Hi')
            ->text('Hi');
        $email->getHeaders()->addIdHeader('Message-ID', 'msg-1@mail.acme.com');
        $email->getHeaders()->addTextHeader('DKIM-Signature', 'v=1; a=rsa-sha256; d=mail.acme.com');
        $email->getHeaders()->addTextHeader('Resent-From', 'other@mail.acme.com');
        $email->getHeaders()->addTextHeader('X-SES-Configuration-Set', 'default');
        $email->getHeaders()->addTextHeader('X-Entity-Ref-ID', '42');

        $payload = $transport->payload($email, Envelope::create($email));

        self::assertSame(['X-Entity-Ref-ID' => '42'], $payload['headers'] ?? null);
    }

    public function testTheEnvelopeDecidesTheRecipients(): void
    {
        $transport = new IsentApiTransport($this->client());
        $email = (new Email())->from('a@acme.com')->to('b@example.com')->bcc('c@example.com')->text('x');
        $html = fopen('php://memory', 'r+');
        self::assertIsResource($html);
        fwrite($html, '<p>stream</p>');
        $email->html($html);
        $envelope = new Envelope(new Address('bounce@acme.com'), [new Address('b@example.com'), new Address('c@example.com'), new Address('d@example.com')]);

        $payload = $transport->payload($email, $envelope);

        self::assertSame('bounce@acme.com', $payload['from']);
        self::assertSame(['b@example.com', 'd@example.com'], $payload['to']);
        self::assertSame(['c@example.com'], $payload['bcc'] ?? null);
        self::assertSame('<p>stream</p>', $payload['html'] ?? null);
        self::assertArrayNotHasKey('subject', $payload);
    }

    private static function headed(): Email
    {
        return (new Email())
            ->from(new Address('hello@mail.acme.com', 'Acme'))
            ->to('amira@example.com')
            ->cc('cc@example.com')
            ->bcc('bcc@example.com', 'hidden@example.com')
            ->text('x');
    }

    public function testWithoutAnExplicitEnvelopeEveryHeaderRecipientIsSent(): void
    {
        $transport = new IsentApiTransport($this->client(self::json(200, ['id' => 'em_1'])));
        $transport->send(self::headed());

        $body = $this->http->lastBody();
        self::assertIsArray($body);
        self::assertSame('"Acme" <hello@mail.acme.com>', $body['from']);
        self::assertSame(['amira@example.com'], $body['to']);
        self::assertSame(['cc@example.com'], $body['cc']);
        self::assertSame(['bcc@example.com', 'hidden@example.com'], $body['bcc']);
    }

    public function testANarrowerEnvelopeDropsCcAndBcc(): void
    {
        $transport = new IsentApiTransport($this->client(self::json(200, ['id' => 'em_1'])));
        // A sandbox listener redirecting every message to one address.
        $transport->send(self::headed(), new Envelope(new Address('hello@mail.acme.com'), [new Address('sandbox@acme.com')]));

        $body = $this->http->lastBody();
        self::assertIsArray($body);
        self::assertSame(['sandbox@acme.com'], $body['to']);
        self::assertArrayNotHasKey('cc', $body);
        self::assertArrayNotHasKey('bcc', $body);
        self::assertSame('"Acme" <hello@mail.acme.com>', $body['from'], 'the same address keeps the display name');
    }

    public function testEachEnvelopeRecipientKeepsItsField(): void
    {
        $transport = new IsentApiTransport($this->client());
        $envelope = new Envelope(new Address('bounces@mail.acme.com'), [new Address('CC@example.com'), new Address('hidden@example.com')]);

        $payload = $transport->payload(self::headed(), $envelope);

        self::assertSame('bounces@mail.acme.com', $payload['from'], 'the envelope sender, as in Symfony\'s API transports');
        self::assertSame(['cc@example.com'], $payload['to'], 'no To recipient left: Cc moves to to');
        self::assertSame(['hidden@example.com'], $payload['bcc'] ?? null);
        self::assertArrayNotHasKey('cc', $payload);
    }

    public function testOnlyBccRecipientsStayHidden(): void
    {
        $transport = new IsentApiTransport($this->client());
        $envelope = new Envelope(new Address('hello@mail.acme.com'), [new Address('bcc@example.com'), new Address('hidden@example.com')]);

        $payload = $transport->payload(self::headed(), $envelope);

        self::assertSame(['bcc@example.com'], $payload['to']);
        self::assertSame(['hidden@example.com'], $payload['bcc'] ?? null);
        self::assertArrayNotHasKey('cc', $payload);
    }

    public function testAWiderEnvelopeAddsRecipientsToTo(): void
    {
        $transport = new IsentApiTransport($this->client());
        $envelope = new Envelope(new Address('hello@mail.acme.com'), [
            new Address('amira@example.com'), new Address('cc@example.com'), new Address('bcc@example.com'),
            new Address('hidden@example.com'), new Address('audit@acme.com'),
        ]);

        $payload = $transport->payload(self::headed(), $envelope);

        self::assertSame(['amira@example.com', 'audit@acme.com'], $payload['to']);
        self::assertSame(['cc@example.com'], $payload['cc'] ?? null);
        self::assertSame(['bcc@example.com', 'hidden@example.com'], $payload['bcc'] ?? null);
    }

    public function testErrorsBecomeTransportExceptions(): void
    {
        $transport = new IsentApiTransport($this->client(self::error(422, 'invalid_from_address', 'Verify the domain.')));
        try {
            $transport->send(self::email());
            self::fail('Expected a TransportException');
        } catch (TransportException $error) {
            self::assertSame('Unable to send an email through isent: Verify the domain. (invalid_from_address).', $error->getMessage());
            self::assertInstanceOf(\Isent\Exception\ApiException::class, $error->getPrevious());
        }
    }

    public function testRawMessagesAreRefused(): void
    {
        $transport = new IsentApiTransport($this->client());
        $this->expectException(TransportException::class);
        $transport->send(new RawMessage('Subject: x'), new Envelope(new Address('a@acme.com'), [new Address('b@example.com')]));
    }

    public function testTheFactory(): void
    {
        $factory = new IsentTransportFactory();
        self::assertTrue($factory->supports(new Dsn('isent+api', 'default')));
        self::assertTrue($factory->supports(new Dsn('isent', 'default')));
        self::assertFalse($factory->supports(new Dsn('smtp', 'default')));

        $transport = $factory->create(Dsn::fromString('isent+api://is_test_key@default?timeout=5&max_retries=0'));
        self::assertInstanceOf(IsentApiTransport::class, $transport);
        self::assertSame('isent+api://default', (string) $transport);

        $client = (new \ReflectionProperty(IsentApiTransport::class, 'client'))->getValue($transport);
        self::assertInstanceOf(Client::class, $client);
        $http = (new \ReflectionProperty(\Isent\Resource\ApiResource::class, 'http'))->getValue($client->emails);
        self::assertInstanceOf(\Isent\Internal\Http::class, $http);
        self::assertSame('https://api.isent.dev/v1', $http->baseUrl);
        self::assertSame(5.0, $http->timeout);
        self::assertSame(0, $http->maxRetries);

        $other = (new \ReflectionProperty(IsentApiTransport::class, 'client'))->getValue($factory->create(Dsn::fromString('isent://k@eu.example.com:8443')));
        self::assertInstanceOf(Client::class, $other);
        $http = (new \ReflectionProperty(\Isent\Resource\ApiResource::class, 'http'))->getValue($other->emails);
        self::assertInstanceOf(\Isent\Internal\Http::class, $http);
        self::assertSame('https://eu.example.com:8443/v1', $http->baseUrl);
    }

    public function testTheFactoryUsesSymfonysHttpClient(): void
    {
        $urls = [];
        $mock = new MockHttpClient(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $method . ' ' . $url;

            return new MockResponse('{"id":"em_7"}', ['http_code' => 200]);
        });
        // How Symfony builds transports from the factories tagged mailer.transport_factory.
        $transport = (new Transport([new IsentTransportFactory(null, $mock)]))->fromString('isent+api://is_test_key@default');
        $sent = $transport->send(self::email());

        self::assertSame('em_7', $sent?->getMessageId());
        self::assertSame(['POST https://api.isent.dev/v1/emails'], $urls);
    }

    public function testTheFactoryRefusesOtherSchemes(): void
    {
        $this->expectException(UnsupportedSchemeException::class);
        (new IsentTransportFactory())->create(new Dsn('smtp', 'default', 'k'));
    }
}
