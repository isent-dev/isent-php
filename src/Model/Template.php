<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class Template extends Model
{
    /**
     * @param list<TemplateVariable> $variables
     */
    public function __construct(
        /** Always "template". */
        public readonly string $object,
        /** Unique id, starts with `tmpl_`. */
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $alias,
        public readonly string $subject,
        /** The preheader inbox lists show after the subject. Sends add it to the top of the html, hidden. */
        public readonly ?string $previewText,
        /**
         * One of `visual`, `html`. visual: built in the dashboard's visual editor, which renders html and text. html:
         * html written by hand. Setting html through the API makes a template html.
         */
        public readonly string $editor,
        public readonly ?string $from,
        public readonly ?string $replyTo,
        public readonly string $html,
        public readonly ?string $text,
        public readonly array $variables,
        /** One of `draft`, `published`. */
        public readonly string $status,
        public readonly ?int $publishedVersion,
        public readonly string $createdAt,
        public readonly string $updatedAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            object: $d->string('object'),
            id: $d->string('id'),
            name: $d->string('name'),
            alias: $d->nullableString('alias'),
            subject: $d->string('subject'),
            previewText: $d->nullableString('preview_text'),
            editor: $d->string('editor'),
            from: $d->nullableString('from'),
            replyTo: $d->nullableString('reply_to'),
            html: $d->string('html'),
            text: $d->nullableString('text'),
            variables: $d->list('variables', TemplateVariable::class),
            status: $d->string('status'),
            publishedVersion: $d->nullableInt('published_version'),
            createdAt: $d->string('created_at'),
            updatedAt: $d->string('updated_at'),
        ), $data);
    }
}
