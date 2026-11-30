<?php

declare(strict_types=1);

require_once __DIR__ . '/../Config/Database.php';

use StokAman\Config\Database;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Method not allowed. Use GET.',
    ]);
    exit;
}

try {
    $pdo = Database::getConnection();
    $stmt = $pdo->query('SELECT 1 AS healthy');
    $result = $stmt ? $stmt->fetch() : false;

    if (!$result || (int) ($result['healthy'] ?? 0) !== 1) {
        throw new RuntimeException('Database health query returned unexpected result.');
    }

    http_response_code(200);
    echo json_encode([
        'status' => 'ok',
        'service' => 'stokaman-app',
        'database' => 'connected',
        'timestamp' => date(DATE_ATOM),
    ]);
} catch (Throwable $e) {
    error_log('[StokAman HealthCheck Error] ' . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'service' => 'stokaman-app',
        'database' => 'disconnected',
        'message' => 'Database connection failed.',
        'timestamp' => date(DATE_ATOM),
    ]);
}