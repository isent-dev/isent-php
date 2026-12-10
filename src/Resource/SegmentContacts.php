<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\SegmentContactRemoved;
use Isent\Model\SegmentContactsAdded;

/**
 * A static segment's members: `$isent->segments->contacts`.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class SegmentContacts extends ApiResource
{
    /**
     * Adds contacts by id or email address (unknown ones are skipped). `POST /segments/{id}/contacts`
     *
     * @param array{contact_ids?: list<string>, emails?: list<string>} $params
     * @param RequestOptions $options
     */
    public function add(string $id, array $params, array $options = []): SegmentContactsAdded
    {
        return $this->model(SegmentContactsAdded::class, 'POST', self::path('/segments/%s/contacts', $id), [], Body::prepare($params), false, $options);
    }

    /**
     * `DELETE /segments/{id}/contacts/{contactId}`
     *
     * @param RequestOptions $options
     */
    public function remove(string $id, string $contactId, array $options = []): SegmentContactRemoved
    {
        return $this->model(SegmentContactRemoved::class, 'DELETE', self::path('/segments/%s/contacts/%s', $id, $contactId), [], null, false, $options);
    }
}
