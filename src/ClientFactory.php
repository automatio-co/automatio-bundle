<?php

namespace Automatio\Bundle;

use Automatio\AutomatioException;
use Automatio\Client;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Makes the client on top of Symfony's HTTP client, so the profiler and your mock client see its requests.
 */
final class ClientFactory
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function create(?string $key): Client
    {
        return new Client((string) $key, $this->send(...), 'symfony');
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{0: int, 1: string}
     */
    private function send(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        try {
            $response = $this->http->request($method, $url, [
                'headers' => $headers,
                'body' => $body ?? '',
                'max_redirects' => 0,
                'timeout' => $timeout,
                'max_duration' => $timeout,
            ]);

            return [$response->getStatusCode(), $response->getContent(false)];
        } catch (TransportExceptionInterface $e) {
            throw new AutomatioException('Automatio could not be reached: '.$e->getMessage(), 0, '', $e);
        }
    }
}
