<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\ApiKey;
use Isent\Model\ApiKeyCreated;
use Isent\Model\Collection;
use Isent\Model\DeletedObject;

/**
 * API keys.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class ApiKeys extends ApiResource
{
    /**
     * The API keys that work now (without tokens): revoked and expired keys are left out. `GET /api-keys`
     *
     * @param RequestOptions $options
     *
     * @return Collection<ApiKey>
     */
    public function list(array $options = []): Collection
    {
        return $this->collection(ApiKey::class, 'GET', '/api-keys', [], null, $options);
    }

    /**
     * Creates a key; the answer carries its token, shown only here. A key created with an API key is tied to it
     * (`parent_key_id`): revoking that key revokes this one too, and it expires when that key does (`expires_at`). To
     * rotate a key, create the replacement in the dashboard or with a key you keep. A team holds at most 50 active
     * keys; past that, this fails with 422 until a key is revoked. `POST /api-keys`
     *
     * @param array{name: string, permission?: 'full_access'|'sending_access', domain_id?: string, mode?: 'live'|'test'} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): ApiKeyCreated
    {
        return $this->model(ApiKeyCreated::class, 'POST', '/api-keys', [], Body::prepare($params), false, $options);
    }

    /**
     * Revokes a key, and the keys created with it (their `parent_key_id`), and the keys those created.
     * `DELETE /api-keys/{id}`
     *
     * @param RequestOptions $options
     */
    public function delete(string $id, array $options = []): DeletedObject
    {
        return $this->model(DeletedObject::class, 'DELETE', self::path('/api-keys/%s', $id), [], null, false, $options);
    }
}
