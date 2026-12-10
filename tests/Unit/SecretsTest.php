<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Model\ApiKeyCreated;
use Isent\Model\WebhookWithSecret;
use Isent\Tests\Support\TestCase;
use Isent\Webhook\WebhookVerifier;

/**
 * Secrets (the API key, a new key's token, a webhook's signing secret) never show in var_dump() or print_r().
 */
final class SecretsTest extends TestCase
{
    private static function dumped(mixed $value): string
    {
        ob_start();
        var_dump($value);

        return (string) ob_get_clean();
    }

    public function testANewApiKeysTokenIsRedactedButReadable(): void
    {
        $client = $this->client(self::json(201, ['token' => 'is_live_SECRET123'] + self::sample('ApiKeyCreated')));
        $key = $client->apiKeys->create(['name' => 'ci']);

        self::assertInstanceOf(ApiKeyCreated::class, $key);
        self::assertSame('is_live_SECRET123', $key->token);
        self::assertSame('is_live_SECRET123', $key->toArray()['token']);
        self::assertStringContainsString('"token":"is_live_SECRET123"', json_encode($key, \JSON_THROW_ON_ERROR));
        foreach ([self::dumped($key), print_r($key, true)] as $shown) {
            self::assertStringNotContainsString('SECRET123', $shown);
            self::assertStringContainsString('[redacted]', $shown);
            self::assertStringContainsString($key->id, $shown);
        }
        self::assertNotNull($key->getLastResponse());
    }

    public function testAWebhooksSigningSecretIsRedactedButReadable(): void
    {
        $client = $this->client(
            self::json(201, ['signing_secret' => 'whsec_TOPSECRET'] + self::sample('WebhookWithSecret')),
            self::json(200, ['signing_secret' => 'whsec_ROTATED'] + self::sample('WebhookWithSecret')),
        );
        $created = $client->webhooks->create(['url' => 'https://example.com/hook', 'events' => ['email.sent']]);
        $rotated = $client->webhooks->rotateSecret('wh_1');

        foreach ([[$created, 'whsec_TOPSECRET'], [$rotated, 'whsec_ROTATED']] as [$hook, $secret]) {
            self::assertInstanceOf(WebhookWithSecret::class, $hook);
            self::assertSame($secret, $hook->signingSecret);
            self::assertSame($secret, $hook->toArray()['signing_secret']);
            self::assertStringContainsString($secret, json_encode($hook, \JSON_THROW_ON_ERROR));
            foreach ([self::dumped($hook), print_r($hook, true)] as $shown) {
                self::assertStringNotContainsString($secret, $shown);
                self::assertStringContainsString('[redacted]', $shown);
                self::assertStringContainsString($hook->url, $shown);
            }
        }
    }

    public function testTheClientNeverShowsTheApiKey(): void
    {
        $client = $this->clientWith(['headers' => ['X-Team' => 'growth-secret']]);
        foreach ([self::dumped($client), print_r($client, true), self::dumped($client->emails), print_r($client->emails, true)] as $shown) {
            self::assertStringNotContainsString('is_test_key', $shown);
            self::assertStringNotContainsString('growth-secret', $shown);
            self::assertStringContainsString('[redacted]', $shown);
            self::assertStringContainsString('https://api.test/v1', $shown);
        }
    }

    public function testTheWebhookVerifierNeverShowsItsKey(): void
    {
        $secret = 'whsec_' . base64_encode('a very secret key');
        $verifier = new WebhookVerifier($secret);
        foreach ([self::dumped($verifier), print_r($verifier, true)] as $shown) {
            self::assertStringNotContainsString('a very secret key', $shown);
            self::assertStringNotContainsString(base64_encode('a very secret key'), $shown);
            self::assertStringContainsString('[redacted]', $shown);
        }
    }
}
