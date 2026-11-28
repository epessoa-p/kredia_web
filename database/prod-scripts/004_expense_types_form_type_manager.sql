-- =====================================================================
-- 004 · Tipos de gasto por empresa, tipo de formulario de categoría,
--       cargo gerente y precios de los planes
-- Reejecutable. Equivale a las migraciones:
--   2026_11_20_000001_create_expense_types_table
--   2026_11_20_000002_category_form_type_and_manager_cargo
--   2026_11_20_000003_set_plan_prices
-- =====================================================================

SET NAMES utf8mb4;

-- ── Tipos de gasto (Luz, Agua, Alquiler…) ───────────────────────────
CREATE TABLE IF NOT EXISTS expense_types (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id  BIGINT UNSIGNED NOT NULL,
    name        VARCHAR(100) NOT NULL,
    category    ENUM('service_expense','operating_expense') NOT NULL DEFAULT 'service_expense',
    icon        VARCHAR(50) NULL,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    UNIQUE KEY expense_types_company_id_name_unique (company_id, name),
    CONSTRAINT expense_types_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'cash_movements' AND column_name = 'expense_type_id');
SET @sql := IF(@c = 0, 'ALTER TABLE cash_movements ADD COLUMN expense_type_id BIGINT UNSIGNED NULL AFTER category', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'cash_movements' AND constraint_name = 'cash_movements_expense_type_id_foreign');
SET @sql := IF(@c = 0, 'ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_expense_type_id_foreign FOREIGN KEY (expense_type_id) REFERENCES expense_types(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Tipos por defecto para TODAS las empresas existentes (no duplica: índice único empresa+nombre).
INSERT IGNORE INTO expense_types (company_id, name, category, icon, active, sort_order, created_at, updated_at)
SELECT c.id, t.name, t.category, t.icon, 1, t.sort_order, NOW(), NOW()
FROM companies c
CROSS JOIN (
    SELECT 'LUZ' name, 'service_expense' category, 'bi-lightning-charge' icon, 1 sort_order UNION ALL
    SELECT 'AGUA', 'service_expense', 'bi-droplet', 2 UNION ALL
    SELECT 'ALQUILER', 'service_expense', 'bi-house', 3 UNION ALL
    SELECT 'INTERNET', 'service_expense', 'bi-wifi', 4 UNION ALL
    SELECT 'TELÉFONO / CRÉDITO CELULAR', 'service_expense', 'bi-phone', 5 UNION ALL
    SELECT 'GAS', 'service_expense', 'bi-fire', 6 UNION ALL
    SELECT 'LIMPIEZA', 'operating_expense', 'bi-stars', 7 UNION ALL
    SELECT 'MATERIAL DE ESCRITORIO', 'operating_expense', 'bi-pencil', 8 UNION ALL
    SELECT 'TRANSPORTE / COMBUSTIBLE', 'operating_expense', 'bi-fuel-pump', 9 UNION ALL
    SELECT 'IMPUESTOS Y PATENTES', 'operating_expense', 'bi-bank', 10 UNION ALL
    SELECT 'MANTENIMIENTO Y REPARACIONES', 'operating_expense', 'bi-tools', 11 UNION ALL
    SELECT 'PUBLICIDAD', 'operating_expense', 'bi-megaphone', 12 UNION ALL
    SELECT 'OTROS GASTOS', 'operating_expense', 'bi-three-dots', 13
) t;

-- ── Tipo de formulario de la prenda por categoría (antes: ids fijos 1, 2, 3) ──
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'credit_categories' AND column_name = 'form_type');
SET @sql := IF(@c = 0, "ALTER TABLE credit_categories ADD COLUMN form_type ENUM('vehicle','jewelry','gas','article') NOT NULL DEFAULT 'article' AFTER slug", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
-- Solo la primera vez (cuando todas siguen en 'article'): equivalencia de los ids antiguos.
UPDATE credit_categories SET form_type = 'vehicle' WHERE id = 1 AND form_type = 'article'
  AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM credit_categories WHERE form_type <> 'article') x);
UPDATE credit_categories SET form_type = 'jewelry' WHERE id = 2 AND form_type = 'article'
  AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM credit_categories WHERE form_type NOT IN ('article','vehicle')) x);
UPDATE credit_categories SET form_type = 'gas' WHERE id = 3 AND form_type = 'article'
  AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM credit_categories WHERE form_type NOT IN ('article','vehicle','jewelry')) x);

-- ── Cargo gerente (antes: solo el cargo con id 1) ───────────────────
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'cargos' AND column_name = 'is_manager');
SET @sql := IF(@c = 0, 'ALTER TABLE cargos ADD COLUMN is_manager TINYINT(1) NOT NULL DEFAULT 0 AFTER name', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
UPDATE cargos SET is_manager = 1 WHERE id = 1 AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM cargos WHERE is_manager = 1) x);

-- ── Precios sugeridos de los planes (Bs/mes), solo si siguen en 0 ───
UPDATE plans SET price = 199, updated_at = NOW() WHERE slug = 'basico'  AND price = 0;
UPDATE plans SET price = 399, updated_at = NOW() WHERE slug = 'pro'     AND price = 0;
UPDATE plans SET price = 799, updated_at = NOW() WHERE slug = 'empresa' AND price = 0;

INSERT INTO migrations (migration, batch)
SELECT m.name, 4 FROM (
    SELECT '2026_11_20_000001_create_expense_types_table' name UNION ALL
    SELECT '2026_11_20_000002_category_form_type_and_manager_cargo' UNION ALL
    SELECT '2026_11_20_000003_set_plan_prices'
) m WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = m.name);
