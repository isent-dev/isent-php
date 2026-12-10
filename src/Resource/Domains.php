<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\Collection;
use Isent\Model\DeletedObject;
use Isent\Model\Domain;

/**
 * Sending domains.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class Domains extends ApiResource
{
    /**
     * Every domain (without its DNS records). `GET /domains`
     *
     * @param RequestOptions $options
     *
     * @return Collection<Domain>
     */
    public function list(array $options = []): Collection
    {
        return $this->collection(Domain::class, 'GET', '/domains', [], null, $options);
    }

    /**
     * Adds a domain; the answer lists the DNS records to publish. `POST /domains`
     *
     * @param array{name: string, region?: string, return_path?: string, open_tracking?: bool, click_tracking?: bool, tls?: 'opportunistic'|'enforced', tracking_subdomain?: string, receiving?: bool} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): Domain
    {
        return $this->model(Domain::class, 'POST', '/domains', [], Body::prepare($params), false, $options);
    }

    /**
     * A domain with its DNS records. `GET /domains/{id}`
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): Domain
    {
        return $this->model(Domain::class, 'GET', self::path('/domains/%s', $id), [], null, false, $options);
    }

    /**
     * Changes tracking, TLS, sending, receiving or the IP pool. `PATCH /domains/{id}`
     *
     * A field left out is unchanged; null removes `tracking_subdomain` and clears `dedicated_ip_id`.
     *
     * @param array{open_tracking?: bool, click_tracking?: bool, tls?: 'opportunistic'|'enforced', tracking_subdomain?: string|null, sending?: bool, receiving?: bool, ip_pool?: 'shared'|'dedicated', dedicated_ip_id?: string|null} $params
     * @param RequestOptions $options
     */
    public function update(string $id, array $params, array $options = []): Domain
    {
        return $this->model(Domain::class, 'PATCH', self::path('/domains/%s', $id), [], Body::prepare($params), false, $options);
    }

    /**
     * Deletes a domain. Its queued and scheduled emails are canceled (status `canceled`, with the reason in `error`).
     * `DELETE /domains/{id}`
     *
     * @param RequestOptions $options
     */
    public function delete(string $id, array $options = []): DeletedObject
    {
        return $this->model(DeletedObject::class, 'DELETE', self::path('/domains/%s', $id), [], null, false, $options);
    }

    /**
     * Checks the DNS records now. `POST /domains/{id}/verify`
     *
     * @param RequestOptions $options
     */
    public function verify(string $id, array $options = []): Domain
    {
        return $this->model(Domain::class, 'POST', self::path('/domains/%s/verify', $id), [], null, false, $options);
    }
}
