<?php

declare(strict_types=1);

namespace Isent\Symfony\Mailer;

use Isent\Client;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;
use Symfony\Component\Mailer\Transport\AbstractTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Creates the isent transport from a DSN: `isent+api://KEY@default` (or `isent://KEY@default`). Another host than
 * `default` sends to `https://HOST[:PORT]/v1`. The DSN options `timeout` (seconds) and `max_retries` are passed to
 * the client. Register it as a service tagged `mailer.transport_factory`.
 */
final class IsentTransportFactory extends AbstractTransportFactory
{
    public function create(Dsn $dsn): TransportInterface
    {
        if (!\in_array($dsn->getScheme(), $this->getSupportedSchemes(), true)) {
            throw new UnsupportedSchemeException($dsn, 'isent', $this->getSupportedSchemes());
        }
        $host = $dsn->getHost();
        $port = $dsn->getPort();
        $baseUrl = $host === 'default' ? null : 'https://' . $host . ($port !== null ? ':' . $port : '') . '/v1';
        $httpClient = $this->client !== null && class_exists(Psr18Client::class) ? new Psr18Client($this->client) : null;
        $timeout = $dsn->getOption('timeout');
        $maxRetries = $dsn->getOption('max_retries');

        $client = new Client(
            apiKey: $this->getUser($dsn),
            baseUrl: $baseUrl,
            timeout: is_numeric($timeout) ? (float) $timeout : 30.0,
            maxRetries: is_numeric($maxRetries) ? (int) $maxRetries : 2,
            httpClient: $httpClient,
        );

        return new IsentApiTransport($client, $this->dispatcher, $this->logger, $host);
    }

    /**
     * @return list<string>
     */
    protected function getSupportedSchemes(): array
    {
        return ['isent', 'isent+api'];
    }
}
