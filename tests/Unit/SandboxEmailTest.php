<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Tests\Support\TestCase;

final class SandboxEmailTest extends TestCase
{
    public function testSimulationReturnsTypedPreviewAndEventWithoutSendingMail(): void
    {
        $client = $this->client(self::json(200, [
            'id' => 'em_test_1',
            'preview' => ['subject' => 'Hello', 'html' => null, 'text' => 'Welcome'],
            'event' => [
                'type' => 'email.received',
                'created_at' => '2026-01-02T03:04:05.000Z',
                'data' => ['email_id' => 'em_test_1'],
            ],
        ]));

        $result = $client->emails->simulate([
            'from' => 'hello@example.com',
            'to' => 'help@example.com',
            'subject' => 'Hello',
            'event' => 'email.received',
            'text' => 'Welcome',
            'variables' => [],
        ]);

        self::assertCount(1, $this->http->requests);
        self::assertSame('/v1/sandbox/emails', $this->http->last()->getUri()->getPath());
        self::assertStringContainsString('"variables":{}', (string) $this->http->last()->getBody());
        self::assertSame('em_test_1', $result->id);
        self::assertSame('Welcome', $result->preview->text);
        self::assertNull($result->preview->html);
        self::assertSame('email.received', $result->event->type);
        self::assertSame('2026-01-02T03:04:05.000Z', $result->event->createdAt);
        self::assertSame(['email_id' => 'em_test_1'], $result->event->data);
    }
}
