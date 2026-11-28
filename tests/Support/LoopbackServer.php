<?php
declare(strict_types=1);

namespace Galaxy\HttpClient\Tests\Support;

use RuntimeException;

final class LoopbackServer
{

    private mixed $process;
    private array $pipes = [];
    private string $log;
    public readonly string $url;

    public function __construct(string $router, array $extra = [])
    {

        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new RuntimeException('Cannot reserve loopback port.');
        }

        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $port = substr($address, strrpos($address, ':') + 1);
        $this->url = 'http://127.0.0.1:' . $port;

        $this->log = tempnam(sys_get_temp_dir(), 'galaxy-http-test-');
        $command = $extra === [] ? [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router]
        : [PHP_BINARY, $router, $port, ...$extra];
        $this->process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $this->log, 'a'],
                2 => ['file', $this->log, 'a']], $this->pipes, dirname($router));
        if (!is_resource($this->process)) {
            unlink($this->log);
            throw new RuntimeException('Cannot start loopback server.');
        }

        fclose($this->pipes[0]);
        for ($attempt = 0; $attempt < 100; $attempt++) {

            $probe = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $error, 0.02);
            if (is_resource($probe)) {
                fclose($probe);
                return;
            }
            usleep(20000);

        }

        $this->stop();
        throw new RuntimeException('Loopback server did not start.');

    }

    public function stop(): void
    {

        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }

        if (is_file($this->log)) {
            unlink($this->log);
        }

    }

}
