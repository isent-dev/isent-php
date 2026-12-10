<?php

declare(strict_types=1);

namespace Isent\Tests\Support;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client that answers from a queue and records every request.
 */
final class MockHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface|\Throwable|\Closure(RequestInterface): ResponseInterface> */
    private array $queue;

    /**
     * @param ResponseInterface|\Throwable|\Closure(RequestInterface): ResponseInterface ...$answers
     */
    public function __construct(ResponseInterface|\Throwable|\Closure ...$answers)
    {
        $this->queue = array_values($answers);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $answer = array_shift($this->queue) ?? throw new \LogicException('No more answers queued for ' . $request->getMethod() . ' ' . $request->getUri());
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer instanceof ResponseInterface ? $answer : $answer($request);
    }

    public function last(): RequestInterface
    {
        return end($this->requests) ?: throw new \LogicException('No request was sent.');
    }

    /**
     * The last request's JSON body, decoded.
     */
    public function lastBody(): mixed
    {
        return json_decode((string) $this->last()->getBody(), true, 512, \JSON_THROW_ON_ERROR);
    }
}
