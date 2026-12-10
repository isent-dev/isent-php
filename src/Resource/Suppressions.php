<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\Collection;
use Isent\Model\DeletedSuppression;
use Isent\Model\Suppression;

/**
 * The suppression list: addresses isent does not send to.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 *
 * @phpstan-type ListSuppressionsParams array{reason?: 'bounce'|'complaint'|'unsubscribe'|'manual', search?: string, limit?: int, after?: string}
 */
final class Suppressions extends ApiResource
{
    /**
     * One page of suppressed addresses, newest first. `GET /suppressions`
     *
     * @param ListSuppressionsParams $params
     * @param RequestOptions $options
     *
     * @return Collection<Suppression>
     */
    public function list(array $params = [], array $options = []): Collection
    {
        return $this->collection(Suppression::class, 'GET', '/suppressions', $params, null, $options);
    }

    /**
     * Every matching suppression, fetching pages as you iterate.
     *
     * @param ListSuppressionsParams $params
     * @param RequestOptions $options
     *
     * @return \Generator<int, Suppression, mixed, void>
     */
    public function iterate(array $params = [], array $options = []): \Generator
    {
        return $this->paginate(Suppression::class, '/suppressions', $params, $options);
    }

    /**
     * Suppresses an address by hand (answers the existing entry when it is already suppressed). `POST /suppressions`
     *
     * @param array{email: string, detail?: string} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): Suppression
    {
        return $this->model(Suppression::class, 'POST', '/suppressions', [], Body::prepare($params), false, $options);
    }

    /**
     * Removes an address from the list, by address or id: isent can send to it again. Complaint suppressions cannot be
     * removed (409 `conflict`). `DELETE /suppressions/{email}`
     *
     * @param RequestOptions $options
     */
    public function delete(string $email, array $options = []): DeletedSuppression
    {
        return $this->model(DeletedSuppression::class, 'DELETE', self::path('/suppressions/%s', $email), [], null, false, $options);
    }
}
