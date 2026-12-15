<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Client;
use Isent\Exception\ApiException;
use Isent\Exception\ErrorName;
use Isent\Model;
use Isent\Model\Collection;
use Isent\Tests\Support\Spec;
use Isent\Webhook\Event;
use PHPUnit\Framework\TestCase;

/**
 * Fails when the OpenAPI document has an operation, a request field, a response field, an enum value, an error name
 * or a webhook event this SDK does not implement, so a contract change breaks CI until the SDK follows it.
 */
final class SpecCoverageTest extends TestCase
{
    /** Schemas that are not a model class of their own. */
    private const NOT_MODELS = ['ApiError', 'WebhookEvent', 'SendEmailRequest', 'AttachmentDownload'];

    /** Request fields the spec lists that the SDK refuses before sending, because the API rejects them. */
    private const NOT_ACCEPTED = ['emails.batch' => ['attachments', 'filename', 'content', 'content_type', 'content_id', 'scheduled_at']];


    /**
     * The SDK method of an operationId: `webhooks.deliveries.replay` is `$client->webhooks->deliveries->replay()`.
     *
     * @return array{object, string}
     */
    public static function method(Client $client, string $operationId): array
    {
        $segments = explode('.', $operationId);
        $method = (string) array_pop($segments);
        $target = $client;
        foreach ($segments as $segment) {
            self::assertTrue(property_exists($target, $segment), "No resource \${$segment} for {$operationId}");
            $target = $target->{$segment};
            self::assertIsObject($target);
        }
        self::assertTrue(method_exists($target, $method), "No method {$method}() for {$operationId}");

        return [$target, $method];
    }

    public function testEveryOperationHasAMethodAcceptingItsFields(): void
    {
        $client = new Client('is_test_key');
        foreach (Spec::operations() as $id => $entry) {
            [$target, $name] = self::method($client, $id);
            $method = new \ReflectionMethod($target, $name);
            $doc = ((new \ReflectionClass($target))->getDocComment() ?: '') . ($method->getDocComment() ?: '');
            $operation = $entry['operation'];

            preg_match_all('/\{([^}]+)\}/', $entry['path'], $params);
            $strings = array_filter($method->getParameters(), static fn(\ReflectionParameter $p): bool => (string) $p->getType() === 'string');
            self::assertCount(\count($params[1]), $strings, "{$id}: one string argument per path parameter");

            $fields = [];
            $values = [];
            foreach (Spec::arr($operation['parameters'] ?? []) as $parameter) {
                $parameter = Spec::arr($parameter);
                if ($parameter['in'] === 'query') {
                    $fields[] = Spec::str($parameter['name']);
                    $values = [...$values, ...self::enumValues(Spec::arr($parameter['schema'] ?? []))];
                }
            }
            $body = $operation['requestBody'] ?? null;
            if (\is_array($body)) {
                $schema = Spec::arr(Spec::arr(Spec::arr($body['content'])['application/json'])['schema']);
                $fields = [...$fields, ...self::fieldNames($schema)];
                $values = [...$values, ...self::enumValues($schema)];
            }
            // A batch takes neither attachments nor scheduling (the API refuses them): its shape leaves them out.
            $fields = array_diff($fields, self::NOT_ACCEPTED[$id] ?? []);
            foreach (array_unique($fields) as $field) {
                self::assertMatchesRegularExpression('/[{,\s]' . preg_quote($field, '/') . '\??:/', $doc, "{$id}: the field {$field} is not in the method's array shape");
            }
            foreach (array_unique($values) as $value) {
                self::assertStringContainsString("'{$value}'", $doc, "{$id}: the value '{$value}' is not in the method's array shape");
            }
            if (isset($operation['x-isent-pagination'])) {
                self::assertTrue(method_exists($target, 'iterate'), "{$id}: paginated, so it needs iterate()");
            }
        }
    }

    public function testEveryResponseFieldIsAProperty(): void
    {
        foreach (Spec::arr(Spec::arr(Spec::document()['components'])['schemas']) as $name => $schema) {
            $name = (string) $name;
            if (\in_array($name, self::NOT_MODELS, true)) {
                continue;
            }
            if (str_ends_with($name, 'List')) {
                self::assertProperties(Collection::class, Spec::arr($schema), $name);
            } elseif (str_ends_with($name, 'Event') && $name !== 'EmailEvent') {
                self::assertProperties('Isent\\Webhook\\Event\\' . $name, Spec::arr($schema), $name);
            } else {
                self::assertProperties('Isent\\Model\\' . $name, Spec::arr($schema), $name);
            }
        }
    }

    public function testEveryWebhookEventIsTyped(): void
    {
        $types = array_keys(Spec::arr(Spec::document()['webhooks']));
        sort($types);
        $known = array_keys(Event\WebhookEvent::TYPES);
        sort($known);
        self::assertSame($types, $known);
        self::assertCount(17, $types);
    }

    public function testEveryErrorNameIsListed(): void
    {
        $names = Spec::arr(Spec::arr(Spec::schema('ApiError')['properties'])['name'])['enum'];
        self::assertSame($names, ErrorName::API);
        foreach (['statusCode' => 'getStatusCode', 'name' => 'getName', 'message' => 'getMessage'] as $field => $getter) {
            self::assertArrayHasKey($field, Spec::arr(Spec::schema('ApiError')['properties']));
            self::assertTrue(method_exists(ApiException::class, $getter));
        }
    }

    public function testListSchemasAreCollections(): void
    {
        self::assertTrue(class_exists(Model\Email::class));
        self::assertSame(['object', 'hasMore', 'data'], array_map(static fn(\ReflectionProperty $p): string => $p->getName(), (new \ReflectionClass(Collection::class))->getProperties(\ReflectionProperty::IS_PUBLIC)));
    }

    /**
     * Every property, at any depth, of a request schema.
     *
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    private static function fieldNames(array $schema): array
    {
        $schema = Spec::resolve($schema);
        $names = [];
        if (isset($schema['items'])) {
            $names = self::fieldNames(Spec::arr($schema['items']));
        }
        foreach (Spec::arr($schema['anyOf'] ?? []) as $option) {
            $names = [...$names, ...self::fieldNames(Spec::arr($option))];
        }
        foreach (Spec::arr($schema['properties'] ?? []) as $name => $property) {
            $names[] = (string) $name;
            $names = [...$names, ...self::fieldNames(Spec::arr($property))];
        }

        return $names;
    }

    /**
     * Every enum value, at any depth, of a request schema.
     *
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    private static function enumValues(array $schema): array
    {
        $schema = Spec::resolve($schema);
        $values = array_map(Spec::str(...), Spec::list($schema['enum'] ?? []));
        if (isset($schema['items'])) {
            $values = [...$values, ...self::enumValues(Spec::arr($schema['items']))];
        }
        foreach (Spec::arr($schema['anyOf'] ?? []) as $option) {
            $values = [...$values, ...self::enumValues(Spec::arr($option))];
        }
        foreach (Spec::arr($schema['properties'] ?? []) as $property) {
            $values = [...$values, ...self::enumValues(Spec::arr($property))];
        }

        return $values;
    }

    /**
     * The enum values of a property itself, or of its items (not of the properties of an object it holds).
     *
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    private static function ownEnumValues(array $schema): array
    {
        $schema = Spec::resolve($schema);
        // Nullable enums include JSON null alongside their named values.
        $values = [];
        foreach (Spec::list($schema['enum'] ?? []) as $value) {
            if ($value !== null) {
                $values[] = Spec::str($value);
            }
        }
        if (isset($schema['items'])) {
            $values = [...$values, ...self::ownEnumValues(Spec::arr($schema['items']))];
        }
        foreach (Spec::arr($schema['anyOf'] ?? []) as $option) {
            $values = [...$values, ...self::ownEnumValues(Spec::arr($option))];
        }

        return $values;
    }

    /**
     * Every property of the schema is a camelCase property of the class, and its doc comment names each value of an
     * enum ("One of `a`, `b`."); inline objects are checked against the class of the property's type.
     *
     * @param array<string, mixed> $schema
     */
    private static function assertProperties(string $class, array $schema, string $where): void
    {
        self::assertTrue(class_exists($class), "{$where}: no class {$class}");
        $reflection = new \ReflectionClass($class);
        foreach (Spec::arr($schema['properties'] ?? []) as $name => $property) {
            $camel = (string) preg_replace_callback('/_([a-z0-9])/', static fn(array $m): string => strtoupper($m[1]), (string) $name);
            self::assertTrue($reflection->hasProperty($camel), "{$where}.{$name}: no property \${$camel} on {$class}");
            $property = Spec::arr($property);
            $doc = (string) $reflection->getProperty($camel)->getDocComment();
            foreach (self::ownEnumValues($property) as $value) {
                self::assertStringContainsString("`{$value}`", $doc, "{$where}.{$name}: the value `{$value}` is not in the property's doc comment");
            }
            $inline = isset($property['properties']) ? $property : (isset($property['items']) ? Spec::arr($property['items']) : null);
            if ($inline === null || !isset($inline['properties'])) {
                continue;
            }
            $type = $reflection->getProperty($camel)->getType();
            $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : '';
            if ($typeName === 'array') {
                // A list of inline objects: the class is in the constructor's @param list<...>.
                $doc = (string) $reflection->getConstructor()?->getDocComment();
                self::assertMatchesRegularExpression('/list<(\w+)>(\|null)? \$' . $camel . '\b/', $doc, "{$where}.{$name}");
                preg_match('/list<(\w+)>(\|null)? \$' . $camel . '\b/', $doc, $match);
                $typeName = $reflection->getNamespaceName() . '\\' . $match[1];
            }
            self::assertProperties($typeName, $inline, "{$where}.{$name}");
        }
    }
}
