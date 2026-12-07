<?php

declare(strict_types=1);

namespace Tests\Http;

use PHPUnit\Framework\TestCase;

final class CartApiTest extends TestCase
{
    private static int $pid;
    private static string $baseUrl;

    public static function setUpBeforeClass(): void
    {
        $port = random_int(18080, 18999);
        self::$baseUrl = 'http://127.0.0.1:' . $port;
        $publicDir = dirname(__DIR__, 2) . '/public';
        $router = $publicDir . '/index.php';

        $cmd = sprintf(
            'php -S 127.0.0.1:%d -t %s %s >/tmp/cart-api-test.log 2>&1 & echo $!',
            $port,
            escapeshellarg($publicDir),
            escapeshellarg($router),
        );

        $output = [];
        exec($cmd, $output);
        self::$pid = (int) ($output[0] ?? 0);

        // Wait until server is ready.
        for ($i = 0; $i < 20; $i++) {
            usleep(50_000);
            $health = @file_get_contents(self::$baseUrl . '/api/catalog');
            if ($health !== false) {
                return;
            }
        }

        self::fail('Failed to start PHP built-in server for HTTP tests.');
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$pid) && self::$pid > 0) {
            if (function_exists('posix_kill')) {
                @posix_kill(self::$pid, defined('SIGTERM') ? SIGTERM : 15);
            } else {
                @exec('kill ' . self::$pid . ' 2>/dev/null');
            }
        }
    }

    public function testCalculateEndpointReturnsSuccessfulResponse(): void
    {
        [$status, $body] = $this->postJson('/api/cart/calculate', [
            'items' => [
                ['product_id' => 1, 'quantity' => 2],
                ['product_id' => 4, 'quantity' => 1],
            ],
            'customer' => ['is_registered' => true],
            'promo_code' => 'WELCOME10',
            'delivery_type' => 'standard',
        ]);

        self::assertSame(200, $status);
        self::assertIsArray($body);
        self::assertSame(6670, $body['total']);
        self::assertSame(0, $body['delivery']['price']);
        self::assertTrue($body['delivery']['is_free']);
        self::assertSame(10, $body['gift']['product_id']);
        self::assertCount(2, $body['payments']);
    }

    public function testInvalidJsonReturnsBadRequest(): void
    {
        [$status, $body] = $this->postRaw('/api/cart/calculate', '{bad', 'application/json');

        self::assertSame(400, $status);
        self::assertSame('INVALID_JSON', $body['error']['code'] ?? null);
    }

    public function testWrongMethodReturnsMethodNotAllowed(): void
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'ignore_errors' => true,
            ],
        ]);

        $raw = file_get_contents(self::$baseUrl . '/api/cart/calculate', false, $context);
        $status = $this->extractStatusCode($http_response_header ?? []);

        self::assertSame(405, $status);
        self::assertIsString($raw);
        $body = json_decode($raw, true);
        self::assertSame('METHOD_NOT_ALLOWED', $body['error']['code'] ?? null);
    }

    public function testUnknownRouteReturnsNotFound(): void
    {
        [$status, $body] = $this->postJson('/nope', []);

        self::assertSame(404, $status);
        self::assertSame('NOT_FOUND', $body['error']['code'] ?? null);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{0:int,1:array<string,mixed>|null}
     */
    private function postJson(string $path, array $payload): array
    {
        return $this->postRaw($path, json_encode($payload, JSON_UNESCAPED_UNICODE), 'application/json');
    }

    /**
     * @return array{0:int,1:array<string,mixed>|null}
     */
    private function postRaw(string $path, string $rawBody, string $contentType): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: {$contentType}\r\n",
                'content' => $rawBody,
                'ignore_errors' => true,
            ],
        ]);

        $raw = file_get_contents(self::$baseUrl . $path, false, $context);
        $status = $this->extractStatusCode($http_response_header ?? []);
        $body = is_string($raw) ? json_decode($raw, true) : null;

        return [$status, is_array($body) ? $body : null];
    }

    /**
     * @param string[] $headers
     */
    private function extractStatusCode(array $headers): int
    {
        foreach ($headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return 0;
    }
}
