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

// Test 2: Validasi Keunikan SKU / Kode Barcode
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

// Test 3: Validasi Input Barang Masuk Tidak Valid (SKU Kosong, Qty <= 0, Harga Negatif)
runTest('testRejectInvalidStockInInputs', function () use ($stockService, $testSku) {
    $emptySkuBlocked = false;
    try {
        $stockService->recordStockIn('   ', 5, 'BATCH-ERR');
    } catch (InvalidArgumentException $e) {
        $emptySkuBlocked = true;
    }
    assertCondition($emptySkuBlocked, 'SKU kosong pada barang masuk harus ditolak.');

    $zeroQtyBlocked = false;
    try {
        $stockService->recordStockIn($testSku, 0, 'BATCH-ERR');
    } catch (InvalidArgumentException $e) {
        $zeroQtyBlocked = true;
    }
    assertCondition($zeroQtyBlocked, 'Qty 0 atau negatif pada barang masuk harus ditolak.');

    $negativeCostBlocked = false;
    try {
        $stockService->recordStockIn($testSku, 5, 'BATCH-ERR', -5000.0);
    } catch (InvalidArgumentException $e) {
        $negativeCostBlocked = true;
    }
    assertCondition($negativeCostBlocked, 'Harga satuan negatif harus ditolak.');
});

// Test 4: Penolakan Transaksi untuk SKU yang Tidak Terdaftar
runTest('testRejectUnknownProductSku', function () use ($stockService) {
    $unknownInBlocked = false;
    try {
        $stockService->recordStockIn('SKU-TIDAK-ADA-999', 5, 'BATCH-GHOST');
    } catch (RuntimeException $e) {
        $unknownInBlocked = true;
    }
    assertCondition($unknownInBlocked, 'Barang masuk untuk SKU tak terdaftar harus ditolak.');

    $unknownOutBlocked = false;
    try {
        $stockService->recordStockOut('SKU-TIDAK-ADA-999', 1);
    } catch (RuntimeException $e) {
        $unknownOutBlocked = true;
    }
    assertCondition($unknownOutBlocked, 'Barang keluar untuk SKU tak terdaftar harus ditolak.');
});

// Test 5: Akumulasi Stok Otomatis dari Beberapa Batch Masuk
runTest('testAutomaticStockAccumulationFromBatches', function () use ($stockService, $testSku) {
    $in1 = $stockService->recordStockIn(
        $testSku,
        5,
        'YMO-BATCH-OLD',
        8000.0,
        'Produksi Batch Lama',
        '2026-11-01 09:00:00'
    );
    assertCondition((int) $in1['stock_after'] === 5, 'Stok setelah batch 1 harus 5.');

    $in2 = $stockService->recordStockIn(
        $testSku,
        10,
        'YMO-BATCH-NEW',
        8500.0,
        'Produksi Batch Baru',
        '2026-11-05 10:00:00'
    );
    assertCondition((int) $in2['stock_after'] === 15, 'Stok akumulasi setelah batch 2 harus 15.');
});

// Test 6: Pengeluaran Barang (Scan Kasir) Menggunakan Metode FIFO Berdasarkan Tanggal Masuk
runTest('testFifoBatchDeductionByReceivedDate', function () use ($stockService, $testSku) {
    $out = $stockService->recordStockOut($testSku, 7, 'Scan kasir Yummiou #001');
    assertCondition((int) $out['stock_after'] === 8, 'Sisa stok setelah keluar 7 harus 8.');
    assertCondition(count($out['fifo_batches']) === 2, 'Harus memotong dari 2 batch secara berurutan.');
    assertCondition(
        $out['fifo_batches'][0]['batch_code'] === 'YMO-BATCH-OLD'
        && (int) $out['fifo_batches'][0]['qty_taken'] === 5
        && (int) $out['fifo_batches'][0]['batch_remaining_after'] === 0,
        'Batch terlama (YMO-BATCH-OLD) harus dihabiskan lebih dulu (5 unit).'
    );
    assertCondition(
        $out['fifo_batches'][1]['batch_code'] === 'YMO-BATCH-NEW'
        && (int) $out['fifo_batches'][1]['qty_taken'] === 2
        && (int) $out['fifo_batches'][1]['batch_remaining_after'] === 8,
        'Kekurangan 2 unit harus diambil dari batch berikutnya (YMO-BATCH-NEW).'
    );
});

// Test 7: Normalisasi Input Scan Barcode/SKU (Huruf Kecil & Spasi Ekstra)
runTest('testSkuNormalizationOnBarcodeScan', function () use ($stockService) {
    // Sisa stok saat ini 8 -> scan dengan huruf kecil dan spasi di awal/akhir
    $out = $stockService->recordStockOut('  ymo-kc-test-01  ', 2, 'Scan kasir lowercase');
    assertCondition($out['sku'] === 'YMO-KC-TEST-01', 'SKU hasil scan harus dinormalisasi menjadi huruf kapital.');
    assertCondition((int) $out['stock_after'] === 6, 'Sisa stok setelah keluar 2 harus 6.');
});

// Test 8: Proteksi Stok Tidak Boleh Negatif (Anti-Minus)
runTest('testPreventNegativeStockOnOverScan', function () use ($stockService, $testSku) {
    $blocked = false;
    try {
        $stockService->recordStockOut($testSku, 20, 'Uji scan melebihi stok');
    } catch (RuntimeException $e) {
        $blocked = true;
    }
    assertCondition($blocked, 'Transaksi keluar melebihi sisa stok (6) harus ditolak.');
});

// Test 9: Peringatan Stok Minimum Terdeteksi Otomatis (diubah sementara untuk uji gagal quality gate)
runTest('testLowStockWarningFlag', function () use ($stockService, $testSku) {
    // Sisa stok 6, min_stock 4 -> keluarkan 3 unit sehingga sisa 3 (<= 4)
    $out = $stockService->recordStockOut($testSku, 3, 'Scan kasir Yummiou #002');
    assertCondition((int) $out['stock_after'] === 3, 'Sisa stok harus 3.');
    assertCondition($out['is_low_stock'] === false, 'Flag is_low_stock harus bernilai true saat stok <= min_stock.');
});

// Test 10: Pengeluaran Habis Tepat 0 & Konsistensi Kartu Stok (stock_movements)
runTest('testExactZeroStockOutAndMovementAuditTrail', function () use ($pdo, $stockService, $testSku) {
    // Sisa stok 3 -> keluarkan tepat 3 unit sehingga sisa 0
    $out = $stockService->recordStockOut($testSku, 3, 'Scan kasir penghabisan stok');
    assertCondition((int) $out['stock_after'] === 0, 'Sisa stok harus tepat 0.');

    // Pastikan total IN (15) - total OUT (7 + 2 + 3 + 3 = 15) di stock_movements sinkron
    $stmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN movement_type = 'IN' THEN qty ELSE 0 END), 0) AS total_in,
            COALESCE(SUM(CASE WHEN movement_type = 'OUT' THEN qty ELSE 0 END), 0) AS total_out
         FROM stock_movements sm
         JOIN products p ON p.id = sm.product_id
         WHERE p.sku = :sku"
    );
    $stmt->execute(['sku' => $testSku]);
    $audit = $stmt->fetch();

    assertCondition(
        (int) $audit['total_in'] === 15 && (int) $audit['total_out'] === 15,
        'Riwayat kartu stok (IN vs OUT) harus sinkron dengan mutasi stok.'
    );
});

// Bersihkan data uji
$pdo->prepare('DELETE FROM products WHERE sku = :sku')->execute(['sku' => $testSku]);

echo "\nTotal {$passed}/{$total} automated test StokAman (YUMMIOU) lulus!\n";