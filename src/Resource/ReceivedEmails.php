<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Http;
use Isent\Model\Collection;
use Isent\Model\ReceivedEmail;
use Isent\Model\ReceivedEmailDetail;

/**
 * Inbound mail and its attachments.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 *
 * @phpstan-type ListReceivedEmailsParams array{limit?: int, after?: string, recipient?: string, query?: string, domain_id?: string}
 */
final class ReceivedEmails extends ApiResource
{
    public readonly ReceivedEmailAttachments $attachments;

    /**
     * @internal
     */
    public function __construct(Http $http)
    {
        parent::__construct($http);
        $this->attachments = new ReceivedEmailAttachments($http);
    }

    /**
     * One page of received emails. GET /received-emails
     *
     * @param ListReceivedEmailsParams $params
     * @param RequestOptions $options
     *
     * @return Collection<ReceivedEmail>
     */
    public function list(array $params = [], array $options = []): Collection
    {
        return $this->collection(ReceivedEmail::class, 'GET', '/received-emails', $params, null, $options);
    }

    /**
     * Fetch matching emails one page at a time.
     *
     * @param ListReceivedEmailsParams $params
     * @param RequestOptions $options
     *
     * @return \Generator<int, ReceivedEmail, mixed, void>
     */
    public function iterate(array $params = [], array $options = []): \Generator
    {
        return $this->paginate(ReceivedEmail::class, '/received-emails', $params, $options);
    }

    /**
     * A received email with its content, headers and attachment metadata. GET /received-emails/{id}
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): ReceivedEmailDetail
    {
        return $this->model(ReceivedEmailDetail::class, 'GET', self::path('/received-emails/%s', $id), [], null, false, $options);
    }
}
