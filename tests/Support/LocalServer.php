<?php

declare(strict_types=1);

namespace Isent\Tests\Support;

/**
 * PHP's built-in web server on a free local port, for tests that need a real socket.
 */
final class LocalServer
{
    /** @var resource */
    private $process;

    public readonly string $url;

    public function __construct(string $router)
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        if ($probe === false) {
            throw new \RuntimeException('No free local port.');
        }
        $address = (string) stream_socket_get_name($probe, false);
        fclose($probe);
        $process = proc_open([\PHP_BINARY, '-S', $address, $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if ($process === false) {
            throw new \RuntimeException('Could not start php -S.');
        }
        $this->process = $process;
        $this->url = 'http://' . $address;
        for ($tries = 0; $tries < 100; ++$tries) {
            $socket = @fsockopen('127.0.0.1', (int) substr($address, (int) strrpos($address, ':') + 1), $errno, $errstr, 0.1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50_000);
        }
        $this->stop();

        throw new \RuntimeException('php -S did not start.');
    }

    public function stop(): void
    {
        if (\is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }
}
