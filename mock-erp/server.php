<?php

declare(strict_types=1);

/**
 * Mock ERP HTTP service for local development and review.
 *
 * Endpoints:
 *   GET  /stock/{sku}/{location}
 *   POST /stock/decrement
 *   POST /stock/set
 *   POST /admin/conflict  (simulate register override)
 */

$storageFile = getenv('MM_ERP_STORAGE') ?: '/tmp/mm-erp-stock.json';
$failureRate = (float) (getenv('MM_ERP_FAILURE_RATE') ?: '0.05');

if (! file_exists($storageFile)) {
    file_put_contents($storageFile, json_encode([], JSON_PRETTY_PRINT));
}

/**
 * @return array<string, array<string, int>>
 */
function loadStock(string $file): array
{
    $raw = file_get_contents($file);
    $data = json_decode($raw ?: '[]', true);

    return is_array($data) ? $data : [];
}

/**
 * @param array<string, array<string, int>> $data
 */
function saveStock(string $file, array $data): void
{
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
}

function simulateLatencyAndFailure(float $failureRate): void
{
    $ms = random_int(100, 3000);
    usleep($ms * 1000);

    if (random_int(1, 100) <= (int) ($failureRate * 100)) {
        http_response_code(503);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Simulated ERP failure']);
        exit;
    }
}

function respond(int $code, array $body): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($body);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

simulateLatencyAndFailure($failureRate);

$stock = loadStock($storageFile);

if ($method === 'GET' && preg_match('#^/stock/([^/]+)/([^/]+)$#', $uri, $matches)) {
    $sku = urldecode($matches[1]);
    $location = urldecode($matches[2]);
    $qty = $stock[$sku][$location] ?? 0;

    respond(200, [
        'sku' => $sku,
        'location_id' => $location,
        'quantity' => $qty,
    ]);
}

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (! is_array($input)) {
    respond(400, ['error' => 'Invalid JSON']);
}

if ($method === 'POST' && $uri === '/stock/decrement') {
    $sku = (string) ($input['sku'] ?? '');
    $location = (string) ($input['location_id'] ?? '');
    $qty = (int) ($input['quantity'] ?? 0);

    if ($sku === '' || $location === '' || $qty <= 0) {
        respond(400, ['error' => 'sku, location_id, and quantity are required']);
    }

    $current = $stock[$sku][$location] ?? 0;
    $stock[$sku][$location] = max(0, $current - $qty);
    saveStock($storageFile, $stock);

    respond(200, [
        'status' => 'decremented',
        'sku' => $sku,
        'location_id' => $location,
        'quantity' => $stock[$sku][$location],
        'correlation_id' => $input['correlation_id'] ?? null,
    ]);
}

if ($method === 'POST' && $uri === '/stock/set') {
    $sku = (string) ($input['sku'] ?? '');
    $location = (string) ($input['location_id'] ?? '');
    $qty = (int) ($input['quantity'] ?? -1);

    if ($sku === '' || $location === '' || $qty < 0) {
        respond(400, ['error' => 'sku, location_id, and quantity are required']);
    }

    $stock[$sku][$location] = $qty;
    saveStock($storageFile, $stock);

    respond(200, [
        'status' => 'set',
        'sku' => $sku,
        'location_id' => $location,
        'quantity' => $qty,
    ]);
}

if ($method === 'POST' && $uri === '/admin/conflict') {
    $sku = (string) ($input['sku'] ?? '');
    $location = (string) ($input['location_id'] ?? '');
    $qty = (int) ($input['quantity'] ?? -1);

    if ($sku === '' || $location === '' || $qty < 0) {
        respond(400, ['error' => 'sku, location_id, and quantity are required']);
    }

    $stock[$sku][$location] = $qty;
    saveStock($storageFile, $stock);

    respond(200, [
        'status' => 'conflict_simulated',
        'message' => 'Manual register adjustment applied at ERP',
        'sku' => $sku,
        'location_id' => $location,
        'quantity' => $qty,
    ]);
}

if ($uri === '/health') {
    respond(200, ['status' => 'ok']);
}

respond(404, ['error' => 'Not found']);
