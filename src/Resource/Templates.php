<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\Collection;
use Isent\Model\DeletedObject;
use Isent\Model\Template;

/**
 * Email templates, sent with `template` in emails.send.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 *
 * @phpstan-type TemplateVariableParams array{key: string, type: 'string'|'number'|'url'|'date', fallback?: string, required?: bool}
 */
final class Templates extends ApiResource
{
    /**
     * Every template. `GET /templates`
     *
     * @param RequestOptions $options
     *
     * @return Collection<Template>
     */
    public function list(array $options = []): Collection
    {
        return $this->collection(Template::class, 'GET', '/templates', [], null, $options);
    }

    /**
     * Creates a draft. `POST /templates`
     *
     * `preview_text` is the preheader inbox lists show after the subject; sends add it to the top of the html, hidden.
     * A variable's `required`: true, a send fails unless it passes the variable (the fallback is not used); false, it
     * is optional (empty without a fallback); left out, the fallback is used, else the send fails.
     *
     * @param array{name: string, alias?: string, subject?: string, preview_text?: string, from?: string, reply_to?: string, html?: string, text?: string, variables?: list<TemplateVariableParams>} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): Template
    {
        return $this->model(Template::class, 'POST', '/templates', [], Body::prepare($params, ['variables.*']), false, $options);
    }

    /**
     * By id or alias. `GET /templates/{id}`
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): Template
    {
        return $this->model(Template::class, 'GET', self::path('/templates/%s', $id), [], null, false, $options);
    }

    /**
     * Changes the draft; publish() makes it live. Setting `html` makes the template an html template (`editor`
     * `html`). A field left out is unchanged; null clears `alias`, `preview_text`, `from`, `reply_to` and `text`.
     * `PATCH /templates/{id}`
     *
     * @param array{name?: string, alias?: string|null, subject?: string, preview_text?: string|null, from?: string|null, reply_to?: string|null, html?: string, text?: string|null, variables?: list<TemplateVariableParams>} $params
     * @param RequestOptions $options
     */
    public function update(string $id, array $params, array $options = []): Template
    {
        return $this->model(Template::class, 'PATCH', self::path('/templates/%s', $id), [], Body::prepare($params, ['variables.*']), false, $options);
    }

    /**
     * `DELETE /templates/{id}`
     *
     * @param RequestOptions $options
     */
    public function delete(string $id, array $options = []): DeletedObject
    {
        return $this->model(DeletedObject::class, 'DELETE', self::path('/templates/%s', $id), [], null, false, $options);
    }

    /**
     * Publishes the draft as the version sends use. `POST /templates/{id}/publish`
     *
     * @param RequestOptions $options
     */
    public function publish(string $id, array $options = []): Template
    {
        return $this->model(Template::class, 'POST', self::path('/templates/%s/publish', $id), [], null, false, $options);
    }
}
