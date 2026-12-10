<?php

declare(strict_types=1);

namespace Isent\Tests\Support;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Wraps a PSR-18 client and records each exchange as it went over the wire.
 */
final class RecordingClient implements ClientInterface
{
    /** @var list<array{method: string, uri: string, query: array<string, string>, headers: array<string, string>, body: mixed, status: int}> */
    public array $exchanges = [];

    public function __construct(private readonly ClientInterface $inner) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = implode(', ', $values);
        }
        $text = (string) $request->getBody();
        parse_str($request->getUri()->getQuery(), $query);
        $response = $this->inner->sendRequest($request);
        /** @var array<string, string> $query */
        $this->exchanges[] = [
            'method' => $request->getMethod(),
            'uri' => (string) $request->getUri(),
            'query' => $query,
            'headers' => $headers,
            'body' => $text === '' ? null : json_decode($text, true, 512, \JSON_THROW_ON_ERROR),
            'status' => $response->getStatusCode(),
        ];

        return $response;
    }
}
