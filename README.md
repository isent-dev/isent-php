# isent for PHP

The official PHP SDK for the [isent](https://isent.dev) email API.

- PHP 8.2+, `strict_types`, fully typed (PHPStan level max).
- Brings no HTTP client of its own: any PSR-18 client works (Guzzle, Symfony HttpClient, ...), found with
  `php-http/discovery`.
- Every API operation: arrays in (snake_case, as in the API reference), readonly typed objects out.
- Automatic idempotency keys, safe retries and a timeout.
- Lazy auto-pagination, attachment helpers and webhook verification with typed events.
- A Laravel mail transport and a Symfony Mailer transport.

## Install

The SDK sends its requests through a PSR-18 HTTP client and brings none of its own, so install one with it. With
Guzzle:

```sh
composer require isent/isent guzzlehttp/guzzle
```

Or with Symfony HttpClient: `composer require isent/isent symfony/http-client nyholm/psr7`. A project that already
has a PSR-18 client and PSR-17 factories (a Laravel app has Guzzle) needs only `composer require isent/isent`.
Without one, `new Client()` throws a `LogicException` that says what to install.

Issues and pull requests are welcome directly in [isent-dev/isent-php](https://github.com/isent-dev/isent-php).

## Quickstart

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Isent\Client;
use Isent\Exception\ApiException;

$isent = new Client('is_live_...'); // or set ISENT_API_KEY and call new Client()

try {
    $email = $isent->emails->send([
        'from' => 'Acme <hello@mail.acme.com>',
        'to' => ['amira@example.com'],
        'subject' => 'Welcome to Acme',
        'html' => '<p>Thanks for signing up.</p>',
    ]);
    echo $email->id; // em_...
} catch (ApiException $error) {
    echo $error->getName(), ': ', $error->getMessage();
}
```

Keep your API key on the server. Test keys (`is_test_...`) work the same way as live keys (`is_live_...`).

### Options

```php
$isent = new Client(
    apiKey: 'is_live_...',              // or ISENT_API_KEY
    baseUrl: 'https://api.isent.dev/v1', // or ISENT_BASE_URL
    timeout: 30.0,                       // seconds per attempt
    maxRetries: 2,                       // retries after the first attempt
    httpClient: $psr18Client,            // any PSR-18 client; discovered when omitted
    requestFactory: $psr17Factory,       // PSR-17 factories; discovered when omitted
    streamFactory: $psr17Factory,
    headers: ['x-team' => 'growth'],     // sent with every request
);
```

Every method takes request options last: `['idempotency_key' => ..., 'timeout' => 10, 'headers' => [...]]`.

The `timeout` reaches Guzzle and Symfony HttpClient on each request. PSR-18 has no timeout setting, so with any
other client, set the timeout on the client itself.

### Resources

`emails`, `receivedEmails` (with `receivedEmails->attachments`), `domains`, `apiKeys`, `contacts` (with `contacts->topics`), `segments` (with `segments->contacts`),
`topics`, `broadcasts`, `templates`, `events`, `webhooks` (with `webhooks->deliveries`) and `suppressions`. Method
names follow the API reference: `list`, `create`, `get`, `update`, `delete` and actions such as `emails->cancel`,
`domains->verify`, `broadcasts->send`, `templates->publish` and `webhooks->rotateSecret`.

```php
$domain = $isent->domains->create(['name' => 'mail.acme.com']);
foreach ($domain->records ?? [] as $record) {
    echo $record->type, ' ', $record->name, ' ', $record->value, PHP_EOL;
}

$contact = $isent->contacts->create([
    'email' => 'amira@example.com',
    'properties' => ['plan' => 'pro', 'signedUpAt' => '2026-12-01'], // your keys, never renamed
]);
$isent->segments->contacts->add('seg_...', ['contact_ids' => [$contact->id]]);
$isent->events->send(['event' => 'signed_up', 'contact_id' => $contact->id]);
```

JSON results are readonly objects with camelCase properties. `toArray()` returns the API's JSON as PHP arrays (where `{}`
and `[]` are both `[]`), and `json_encode($result)` gives back the API's JSON exactly. Maps that hold your own data
(`properties`, `headers`, `template.variables`, `filter`, `payload`, event `data`) stay plain arrays with their keys
untouched. Big integers are kept as digit strings, never rounded.

In requests, every value the API types as an object is sent as a JSON object, even when it is empty or its keys are
`0, 1, ...`: `'payload' => ['first', 'second']` is sent as `{"0": "first", "1": "second"}`. Lists stay lists, and
inside your maps a PHP list is a JSON array (pass a `stdClass` or `ArrayObject` for an object there). Strings must be
UTF-8: anything else throws an `InvalidArgumentException` that names the field. Floats are sent in their shortest
exact form whatever `serialize_precision` is set to.

### Receive email

Use `recipient`, `domain_id` or `query` to filter a page of messages. Fetch the detail to read the body and
attachment metadata. Downloads return the original bytes as a PHP string. Treat message bodies and attachments
as untrusted input.

```php
$page = $isent->receivedEmails->list(['recipient' => 'help@example.com', 'limit' => 10]);
foreach ($page->data as $summary) {
    $message = $isent->receivedEmails->get($summary->id);
    foreach ($message->attachments as $attachment) {
        if ($attachment->available && $attachment->id !== null) {
            $bytes = $isent->receivedEmails->attachments->download($message->id, $attachment->id);
        }
    }
}
```

### Simulate email

Use a test key without a domain restriction to preview a message and its unsigned sample event without delivering email.

```php
$sample = $isent->emails->simulate([
    'from' => 'hello@example.com',
    'to' => 'amira@example.com',
    'subject' => 'Welcome',
    'text' => 'Thanks for signing up.',
    'event' => 'email.delivered',
]);
echo $sample->preview->text, PHP_EOL, $sample->event->type;
```

### Response headers

```php
$email = $isent->emails->send($params);
$response = $email->getLastResponse();

$response->statusCode;            // 200
$response->requestId();           // for support requests
$response->idempotentReplayed();  // true when this answer was replayed for a reused key
$response->rateLimitRemaining();
$response->header('ratelimit-reset');
```

### Secrets

`var_dump()` and `print_r()` never show the API key (of the client, its resources and its Symfony and Laravel
transports), a new key's `token` (`apiKeys->create`) or a webhook's `signingSecret` (`webhooks->create`,
`webhooks->rotateSecret`): they show `[redacted]`. The properties, `toArray()` and `json_encode()` keep the real value,
so you can store it. `var_export()` and `(array)` casts cannot be hooked and show every property.

## Errors

Everything the SDK throws extends `Isent\Exception\IsentException`, with `getName()`, `getMessage()`,
`getStatusCode()`, `getRequestId()` and `getHeaders()`.

| Class                         | When                                                                                     |
| ----------------------------- | ---------------------------------------------------------------------------------------- |
| `ApiException`                | The API answered with an error. `getName()` is the API's error name, such as `validation_error`, `rate_limit_exceeded` or `not_found`; `getStatusCode()` is the HTTP status. An answer the SDK cannot read is `unknown_error`. |
| `NetworkException`            | No answer: `network_error`, or `timeout` when the timeout passed.                        |
| `InvalidAttachmentException`  | An attachment could not be read: `invalid_attachment`.                                   |
| `MissingApiKeyException`      | No API key was given and `ISENT_API_KEY` is not set: `missing_api_key`.                  |
| `WebhookVerificationException`| A webhook failed verification. `getReason()` says why.                                  |

```php
use Isent\Exception\ApiException;
use Isent\Exception\ErrorName;
use Isent\Exception\IsentException;

try {
    $isent->emails->send($params);
} catch (ApiException $error) {
    if ($error->getName() === ErrorName::RATE_LIMIT_EXCEEDED) {
        // retry later; $error->getHeaders()['retry-after'] says when
    }
    error_log(sprintf('%s (%d, request %s)', $error->getMessage(), $error->getStatusCode(), $error->getRequestId()));
} catch (IsentException $error) {
    // network_error, timeout, invalid_attachment, ...
}
```

Error names the SDK does not know yet are kept as they are.

An id that is empty, `.` or `..` throws `InvalidArgumentException` and nothing is sent: once the URL is normalised it
would reach another endpoint. API requests never follow a redirect with Guzzle or Symfony HttpClient (the API key
would go along): a 3xx answer throws `unknown_error` with its status. Configure any other PSR-18 client not to follow
redirects.

## Retries and timeouts

Requests that are safe to repeat are retried up to `maxRetries` times (2 by default): `GET` requests, and `POST`
requests that carry an `Idempotency-Key`. They are retried on `429`, on `5xx` other than `501`, and on network
errors and timeouts.

The SDK waits as long as `retry-after` asks (seconds or an HTTP date). When that is more than 60 seconds, it throws
the error at once instead of waiting. Otherwise it waits a random time (full jitter) up to 0.5 s, then 1 s, 2 s and
so on, never more than 8 s.

`timeout` (30 s by default) applies to each attempt. Set it per client or per call:

```php
$isent->emails->list(['limit' => 100], ['timeout' => 5]);
$isent = new Client(maxRetries: 0); // no retries
```

## Idempotency

`emails->send`, `emails->batch` and `events->send` get an `Idempotency-Key` (a UUID v7) on every call, and retries
reuse it, so a retried send never delivers twice. Pass your own key to make a send safe across processes, such as a
queued job that may run again:

```php
$isent->emails->send($params, ['idempotency_key' => "welcome/{$user->id}"]);
```

A key may also come as an `Idempotency-Key` header in that call's `headers`. Empty or blank keys count as no key. An
`Idempotency-Key` in the client's `headers` is never sent (one fixed key would turn every later send into a replay of
the first), and the key is sent once. No other operation sends an `Idempotency-Key`, even when a call passes one.
A replayed answer has `$email->getLastResponse()->idempotentReplayed() === true`.

## Pagination

`list()` returns one page, a `Collection` with `data` and `hasMore`. `iterate()` returns a lazy `Generator` over
every item, fetching the next page (`after` the last id) only when you reach it:

```php
foreach ($isent->contacts->iterate(['limit' => 100]) as $contact) {
    echo $contact->email, PHP_EOL;
}

$page = $isent->emails->list(['limit' => 20]);
foreach ($page as $email) { /* ... */ }
if ($page->hasMore) {
    $next = $isent->emails->list(['limit' => 20, 'after' => $page->data[count($page->data) - 1]->id]);
}
```

`iterate()` exists on `emails`, `receivedEmails`, `contacts`, `broadcasts`, `suppressions` and `webhooks->deliveries`.

## Attachments

Attachments go to the API as base64. Give each one as an array in the API's shape, or with `path`, `url` or a
stream, or as an `Isent\Attachment`:

```php
use Isent\Attachment;

$isent->emails->send([
    'from' => 'Acme <billing@mail.acme.com>',
    'to' => ['amira@example.com'],
    'subject' => 'Your invoice',
    'html' => '<img src="cid:logo" alt="Acme"><p>Attached.</p>',
    'attachments' => [
        ['path' => '/srv/invoices/1042.pdf'],                        // filename from the path
        ['url' => 'https://files.acme.com/terms.pdf'],               // downloaded within the call's timeout
        ['filename' => 'report.csv', 'content' => fopen('php://temp', 'r+')], // a stream
        ['filename' => 'hello.txt', 'content' => base64_encode('Hello')],    // already base64
        Attachment::fromContent($pdfBytes, 'receipt.pdf', 'application/pdf'),
        Attachment::fromPath('/srv/logo.png', 'logo.png', contentId: 'logo'),
        Attachment::fromStream($psr7Stream, 'export.zip'),
    ],
]);
```

To display an attachment inline, pass `contentId` to any attachment factory or use `'content_id' => 'logo'`
in an attachment array. Use a bare ID of 1–78 characters, unique within the message, with an optional
`@domain` suffix. Only the HTML reference includes `cid:`. Omit angle brackets from the ID. Sent attachment
metadata exposes `contentId` alongside `contentType`. Batch sends do not accept attachments.

A file that cannot be read, a failed download or a missing filename throws `InvalidAttachmentException`
(`invalid_attachment`) before anything is sent. A `url` must be `http` or `https`; the SDK follows up to 10 redirects
itself, only to `http` or `https` and never from `https` to `http`, and stops past 3 MB (with Guzzle and Symfony
HttpClient the download itself is cut off there). If you pass a custom `$httpClient` to `new Client(...)`, do not
configure default credentials or `Authorization` headers on it (including Guzzle and Symfony HttpClient, as attachment
URLs are fetched with that client too), and disable automatic redirects on non-Guzzle/Symfony PSR-18 clients. Only pass
`path` or `url` from sources your application trusts; for caller-supplied uploads, validate the bytes yourself and pass
`content`.

## Webhooks

isent signs webhooks with [Standard Webhooks](https://www.standardwebhooks.com). Verify each request with the raw
body, exactly as received, and your endpoint's `whsec_` signing secret. Verification returns a typed event (one class
per event type, all under `Isent\Webhook\Event`), or throws a `WebhookVerificationException` whose `getReason()` is
`missing_headers`, `invalid_timestamp`, `timestamp_too_old`, `timestamp_too_new`, `invalid_secret`,
`invalid_signature` or `invalid_payload`. Timestamps more than 5 minutes away from now are refused.

```php
use Isent\Webhook\Event;
use Isent\Webhook\WebhookVerifier;

$verifier = new WebhookVerifier($secret); // whsec_...
$event = $verifier->verify($rawBody, $headers); // or $verifier->verifyRequest($psr7ServerRequest)

match (true) {
    $event instanceof Event\EmailBouncedEvent => suppress($event->data->to, $event->data->event->bounceType),
    $event instanceof Event\ContactCreatedEvent => welcome($event->data->email),
    default => null, // Event\UnknownWebhookEvent for types newer than this SDK
};
```

Deliveries are retried; deduplicate on the `webhook-id` header, which is the same on every retry and replay. In
tests, `$verifier->headers($id, time(), $payload)` signs a payload the way isent does.

### Laravel

```php
// routes/web.php (exclude the route from CSRF protection)
use Illuminate\Http\Request;
use Isent\Exception\WebhookVerificationException;
use Isent\Webhook\WebhookVerifier;

Route::post('/webhooks/isent', function (Request $request) {
    try {
        $event = (new WebhookVerifier(config('services.isent.webhook_secret')))
            ->verify($request->getContent(), $request->headers->all());
    } catch (WebhookVerificationException) {
        abort(400);
    }
    ProcessIsentEvent::dispatch($event->toArray());

    return response()->noContent();
});
```

### Symfony

```php
use Isent\Exception\WebhookVerificationException;
use Isent\Webhook\WebhookVerifier;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/webhooks/isent', methods: ['POST'])]
public function isent(Request $request): Response
{
    try {
        $event = (new WebhookVerifier($this->webhookSecret))->verify($request->getContent(), $request->headers->all());
    } catch (WebhookVerificationException) {
        return new Response(status: 400);
    }
    // handle $event

    return new Response(status: 204);
}
```

## Laravel mail

The service provider is auto-discovered. It registers `Isent\Client` as a singleton (also as `app('isent')`) and
an `isent` mail transport. Set the key and the mailer in `.env`:

```dotenv
ISENT_API_KEY=is_live_...
MAIL_MAILER=isent
```

That is all: `Mail::to($user)->send(new Welcome($user))` now sends through isent. The `isent` mailer is added for
you when `config/mail.php` has none. To set it yourself, or to give a mailer its own key or API URL (what a mailer
leaves out comes from `services.isent`):

```php
// config/mail.php
'mailers' => [
    'isent' => ['transport' => 'isent'],
    'marketing' => ['transport' => 'isent', 'key' => env('ISENT_MARKETING_KEY')],
],

// config/services.php (optional; ISENT_API_KEY and ISENT_BASE_URL are read anyway)
'isent' => [
    'key' => env('ISENT_API_KEY'),
    'base_url' => env('ISENT_BASE_URL'),
    'webhook_secret' => env('ISENT_WEBHOOK_SECRET'),
],
```

For Symfony and Laravel, reference the explicit Content-ID of an inline MIME part in your HTML. For example,
use `$part->asInline()->setContentId('logo@example.com')` with `<img src="cid:logo@example.com">`.

Mailable tags and metadata become isent tags; attachments, CC, BCC, reply-to and custom headers are sent as well.

## Symfony Mailer

Register the transport factory, then use an `isent+api://` DSN:

```yaml
# config/services.yaml
services:
    Isent\Symfony\Mailer\IsentTransportFactory:
        parent: mailer.transport_factory.abstract
        tags: ['mailer.transport_factory']
```

```dotenv
MAILER_DSN=isent+api://is_live_...@default
# options: isent+api://KEY@default?timeout=10&max_retries=3
```

Outside the framework:

```php
use Isent\Symfony\Mailer\IsentTransportFactory;
use Symfony\Component\Mailer\Transport;

$transport = (new Transport([new IsentTransportFactory()]))->fromString('isent+api://is_live_...@default');
```

`TagHeader` and `MetadataHeader` become isent tags, and the message id that isent returns (`em_...`) is the sent
message's id.

The envelope decides who receives a message, as with SMTP. When an envelope listener narrows or redirects the
recipients (for example `framework.mailer.envelope.recipients` for a sandbox address), only those addresses get the
message: To, Cc and Bcc addresses outside the envelope are left out. Each envelope recipient keeps its To, Cc or Bcc
field, and one the headers do not list is sent in `to`, as in Symfony's own API transports. `from` is the envelope
sender (the From address unless you set one), with the From header's display name when the address is the same. API errors are thrown as Symfony's `TransportException`, with the `ApiException` as the previous
exception.

## Development

Tests run directly from this repository checkout (which includes `openapi/isent.openapi.json` and `tests/Contract/`). PHP is only needed inside Docker:

```sh
docker run --rm -v "$PWD:/repo" -w /repo composer:2 sh -c \
  'composer install && composer lint && composer test'
```

`composer lint` runs php-cs-fixer (PER-CS 2.0) in dry-run mode and PHPStan at level max. `composer test` runs the unit
tests, including a test that fails when `openapi/isent.openapi.json` has an operation, field, error name or webhook
event this SDK does not implement. `composer test:contract` runs the shared scenarios in `tests/Contract` against a
Prism mock of the spec, which it starts from the locked `scripts/prism/node_modules/.bin/prism` (run
`bun install --frozen-lockfile --ignore-scripts` inside `scripts/prism`), or against `ISENT_CONTRACT_URL`.

## License

MIT
