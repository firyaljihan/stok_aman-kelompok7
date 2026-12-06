INSERT IGNORE INTO users (username, password_hash) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

INSERT IGNORE INTO categories (name) VALUES
('Bahan Baku'),
('Aksesoris'),
('Produk Jadi');

INSERT IGNORE INTO suppliers (name, `e-commerce`, `link`) VALUES
('PT Liontin Cinta', 'Shopee', 'https://s.shopee.co.id/8pnD4Eemgr'),
('PT Hanan.Daily', 'Shopee', 'https://s.shopee.co.id/LoE483yBH');

INSERT IGNORE INTO products (sku, name, category_id, supplier_id, min_stock)
SELECT
    'SKU-28112620',
    'Cat Plushie',
    (SELECT id FROM categories WHERE name = 'Bahan Baku' LIMIT 1),
    (SELECT id FROM suppliers WHERE name = 'PT Liontin Cinta' LIMIT 1),
    5
WHERE NOT EXISTS (SELECT 1 FROM products WHERE sku = 'SKU-28112620');

INSERT IGNORE INTO products (sku, name, category_id, supplier_id, min_stock)
SELECT
    'SKU-27112620',
    'Ribbon Chain',
    (SELECT id FROM categories WHERE name = 'Aksesoris' LIMIT 1),
    (SELECT id FROM suppliers WHERE name = 'PT Liontin Cinta' LIMIT 1),
    5
WHERE NOT EXISTS (SELECT 1 FROM products WHERE sku = 'SKU-27112620');