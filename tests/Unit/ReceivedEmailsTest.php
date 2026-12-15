<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Exception\ApiException;
use Isent\Tests\Support\TestCase;
use Nyholm\Psr7\Response;

final class ReceivedEmailsTest extends TestCase
{
    public function testDetailKeepsHeadersAndUnavailableAttachmentMetadata(): void
    {
        $data = [
            'headers' => ['X-Client-Id' => '0123'],
            'text' => null,
            'html' => '<p>Hello</p>',
            'attachments' => [['id' => null, 'available' => false, 'disposition' => null] + self::sample('ReceivedEmailAttachment')],
        ] + self::sample('ReceivedEmailDetail');
        $client = $this->client(self::json(200, $data));

        $email = $client->receivedEmails->get('em_1');

        self::assertSame(['X-Client-Id' => '0123'], $email->headers);
        self::assertNull($email->text);
        self::assertSame('<p>Hello</p>', $email->html);
        self::assertNull($email->attachments[0]->id);
        self::assertNull($email->attachments[0]->disposition);
        self::assertFalse($email->attachments[0]->available);
    }

    public function testRejectsNonStringHeaderValues(): void
    {
        $client = $this->client(self::json(200, ['headers' => ['X-Order' => 42]] + self::sample('ReceivedEmailDetail')));

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('an object with string values');
        $client->receivedEmails->get('em_1');
    }

    public function testDownloadPreservesEmptyAndJsonFilesAndRetriesTransientErrors(): void
    {
        $client = $this->client(
            self::error(503, 'internal_server_error'),
            new Response(200, ['content-type' => 'application/octet-stream'], ''),
            new Response(200, ['content-type' => 'application/octet-stream'], '{"ok":true}'),
        );

        self::assertSame('', $client->receivedEmails->attachments->download('em_1', 'att_1'));
        self::assertSame('{"ok":true}', $client->receivedEmails->attachments->download('em_1', 'att_2'));
        self::assertCount(1, $this->waits);
    }

    public function testDownloadReportsJsonErrorsWithRequestId(): void
    {
        $client = $this->client(self::error(404, 'not_found', 'Attachment unavailable.', ['x-request-id' => 'req_1']));

        try {
            $client->receivedEmails->attachments->download('em_1', 'att_1');
            self::fail('Expected an API error.');
        } catch (ApiException $error) {
            self::assertSame(404, $error->getStatusCode());
            self::assertSame('not_found', $error->getName());
            self::assertSame('Attachment unavailable.', $error->getMessage());
            self::assertSame('req_1', $error->getRequestId());
        }
    }
}
