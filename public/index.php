<?php

declare(strict_types=1);

use App\DTO\CartCalculationRequest;
use App\Exception\DomainException;
use App\Repository\CategoryRepository;
use App\Repository\ConfigRepository;
use App\Repository\ProductRepository;
use App\Repository\PromoCodeRepository;
use App\Service\CartCalculator;
use App\Service\CategoryDiscountResolver;
use App\Service\Clock\SystemClock;
use App\Service\PromoCodeResolver;

date_default_timezone_set('Europe/Moscow');

require_once __DIR__ . '/../vendor/autoload.php';

header('Content-Type: application/json; charset=utf-8');

/**
 * @param array<string, mixed> $payload
 */
function jsonResponse(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * @return array<string, mixed>
 */
function readJsonBody(): array
{
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || trim($rawBody) === '') {
        jsonResponse([
            'error' => [
                'code' => 'INVALID_JSON',
                'message' => 'Request body must be a non-empty JSON object.',
                'details' => [],
            ],
        ], 400);
    }

    $decoded = json_decode($rawBody, true);
    if (!is_array($decoded)) {
        jsonResponse([
            'error' => [
                'code' => 'INVALID_JSON',
                'message' => 'Request body must be valid JSON object.',
                'details' => [],
            ],
        ], 400);
    }

    return $decoded;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = parse_url($uri, PHP_URL_PATH) ?: '/';

if ($path === '/' && $method === 'GET') {
    jsonResponse(['status' => 'ok']);
}

if ($path !== '/api/cart/calculate') {
    jsonResponse([
        'error' => [
            'code' => 'NOT_FOUND',
            'message' => 'Route not found.',
            'details' => ['path' => $path],
        ],
    ], 404);
}

if ($method !== 'POST') {
    header('Allow: POST');
    jsonResponse([
        'error' => [
            'code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Method not allowed. Use POST.',
            'details' => ['method' => $method],
        ],
    ], 405);
}

try {
    $payload = readJsonBody();
    $request = CartCalculationRequest::fromArray($payload);

    $dataDir = dirname(__DIR__) . '/data';
    $clock = new SystemClock('Europe/Moscow');

    $calculator = new CartCalculator(
        new ProductRepository($dataDir),
        new ConfigRepository($dataDir),
        new CategoryDiscountResolver(new CategoryRepository($dataDir), $clock),
        new PromoCodeResolver(new PromoCodeRepository($dataDir), $clock),
    );

    $response = $calculator->calculate($request);
    jsonResponse($response->jsonSerialize(), 200);
} catch (DomainException $exception) {
    jsonResponse([
        'error' => [
            'code' => $exception->getErrorCode(),
            'message' => $exception->getMessage(),
            'details' => $exception->getDetails(),
        ],
    ], $exception->getStatusCode());
} catch (Throwable) {
    jsonResponse([
        'error' => [
            'code' => 'INTERNAL_ERROR',
            'message' => 'Unexpected server error.',
            'details' => [],
        ],
    ], 500);
}
