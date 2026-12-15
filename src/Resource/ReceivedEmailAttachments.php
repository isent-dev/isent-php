<?php

declare(strict_types=1);

namespace Isent\Resource;

/**
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class ReceivedEmailAttachments extends ApiResource
{
    /**
     * Returns the original attachment bytes. GET /received-emails/{id}/attachments/{attachment_id}
     *
     * @param RequestOptions $options
     */
    public function download(string $id, string $attachmentId, array $options = []): string
    {
        return $this->http->download(self::path('/received-emails/%s/attachments/%s', $id, $attachmentId), $options);
    }
}
