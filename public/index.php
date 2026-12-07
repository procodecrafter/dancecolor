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

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = parse_url($uri, PHP_URL_PATH) ?: '/';

// Let PHP built-in server serve existing static files (css/js/images) directly.
$staticFile = __DIR__ . $path;
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file($staticFile)) {
    return false;
}

/**
 * @param array<string, mixed> $payload
 */
function jsonResponse(array $payload, int $statusCode = 200): never
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function htmlResponse(string $filePath): never
{
    if (!is_file($filePath)) {
        jsonResponse([
            'error' => [
                'code' => 'NOT_FOUND',
                'message' => 'Page not found.',
                'details' => [],
            ],
        ], 404);
    }

    header('Content-Type: text/html; charset=utf-8');
    http_response_code(200);
    readfile($filePath);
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

$dataDir = dirname(__DIR__) . '/data';

if ($path === '/' && $method === 'GET') {
    htmlResponse(__DIR__ . '/cart.html');
}

if ($path === '/api/catalog' && $method === 'GET') {
    $config = (new ConfigRepository($dataDir))->get();
    $products = array_values(array_filter(
        (new ProductRepository($dataDir))->allIndexedById(),
        static fn ($product): bool => $product->id !== $config->giftProductId,
    ));

    $promoCodes = [];
    foreach ((new PromoCodeRepository($dataDir))->allIndexedByCode() as $promoCode) {
        $promoCodes[] = [
            'code' => $promoCode->code,
            'discount_percent' => $promoCode->discountPercent,
            'min_order_amount' => $promoCode->minOrderAmount,
            'starts_at' => $promoCode->startsAt,
            'ends_at' => $promoCode->endsAt,
        ];
    }

    $deliveryOptions = [];
    foreach ($config->deliveryOptions as $option) {
        $deliveryOptions[] = [
            'type' => $option->type,
            'label' => $option->label,
            'price' => $option->price,
        ];
    }

    jsonResponse([
        'products' => array_map(static fn ($product): array => [
            'id' => $product->id,
            'name' => $product->name,
            'price' => $product->price,
            'category_ids' => $product->categoryIds,
            'legal_entity_id' => $product->legalEntityId,
        ], $products),
        'promo_codes' => $promoCodes,
        'delivery_options' => $deliveryOptions,
        'registered_customer_discount_percent' => $config->registeredCustomerDiscountPercent,
        'free_delivery_and_gift_threshold' => $config->freeDeliveryAndGiftThreshold,
    ]);
}

if ($path === '/api/cart/calculate') {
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
}

jsonResponse([
    'error' => [
        'code' => 'NOT_FOUND',
        'message' => 'Route not found.',
        'details' => ['path' => $path],
    ],
], 404);
