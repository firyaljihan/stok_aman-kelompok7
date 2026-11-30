<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Config/Database.php';
require_once __DIR__ . '/../src/Inventory/StockService.php';

use StokAman\Config\Database;
use StokAman\Inventory\StockService;

$passed = 0;
$total = 0;

function runTest(string $testName, callable $fn): void
{
    global $passed, $total;
    $total++;
    try {
        $fn();
        $passed++;
        echo "[PASS] ({$total}) {$testName}\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "[FAIL] ({$total}) {$testName}: {$e->getMessage()}\n");
        exit(1);
    }
}

function assertCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = Database::getConnection();
$stockService = new StockService($pdo);

// Test 1: Koneksi Database & Data Seed Awal
runTest('testDatabaseConnectionAndSeedAdmin', function () use ($pdo) {
    $stmt = $pdo->prepare('SELECT id, username FROM users WHERE username = :u LIMIT 1');
    $stmt->execute(['u' => 'admin']);
    $admin = $stmt->fetch();
    assertCondition(is_array($admin) && $admin['username'] === 'admin', 'User seed admin tidak ditemukan di database.');
});

// Bersihkan & siapkan produk uji YUMMIOU Keychain
$testSku = 'YMO-KC-TEST-01';
$pdo->prepare('DELETE FROM products WHERE sku = :sku')->execute(['sku' => $testSku]);
$pdo->prepare('INSERT INTO products (sku, name, min_stock) VALUES (:sku, :name, :min)')
    ->execute(['sku' => $testSku, 'name' => 'Keychain Acrylic Yummiou Uji', 'min' => 4]);

// Test 2: Aturan Bisnis 3 - Keunikan SKU / Kode Barcode
runTest('testUniqueSkuBarcodeConstraint', function () use ($pdo, $testSku) {
    $duplicateBlocked = false;
    try {
        $pdo->prepare('INSERT INTO products (sku, name, min_stock) VALUES (:sku, :name, :min)')
            ->execute(['sku' => $testSku, 'name' => 'Keychain Duplikat', 'min' => 2]);
    } catch (PDOException $e) {
        $duplicateBlocked = true;
    }
    assertCondition($duplicateBlocked, 'Database mengizinkan SKU duplikat padahal harus unik.');
});

