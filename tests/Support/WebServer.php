<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Support;

/** PHP's built-in server on a free port, for as long as the object lives. */
final class WebServer
{
    public readonly string $url;

    /** @var resource */
    private $process;

    /** @param array<string, string> $env */
    public function __construct(string $router, array $env = [])
    {
        $address = self::freeAddress();

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open(
            [PHP_BINARY, '-S', $address, '-t', dirname($router), $router],
            [['file', $null, 'r'], ['file', $null, 'w'], ['file', $env['LOG'] ?? $null, 'a']],
            $pipes,
            env_vars: $env + getenv(),
        );
        if ($process === false) {
            throw new \RuntimeException('Could not start a web server');
        }
        $this->process = $process;
        $this->url = "http://$address";

        for ($i = 0; $i < 100; $i++) {
            $connection = @stream_socket_client("tcp://$address", timeout: 0.1);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }

        throw new \RuntimeException("The web server on $address does not answer");
    }

    private static function freeAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0') ?: throw new \RuntimeException('No free port');
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return $address;
    }

    public function __destruct()
    {
        $this->stop();
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }

    /**
     * @param list<string> $headers
     *
     * @return array{int, string} status and body
     */
    public function post(string $path, string $body, array $headers): array
    {
        $curl = curl_init($this->url . $path);
        curl_setopt_array($curl, [
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $reply = (string) curl_exec($curl);

        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $reply];
    }
}
