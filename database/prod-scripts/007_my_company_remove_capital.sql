-- =====================================================================
-- 007 · Menú "Mi empresa" y eliminación del módulo Capital
-- Reejecutable. Equivale a la migración:
--   2026_11_23_000001_my_company_and_remove_capital
-- Requiere 006 (tablas finance_accounts / finance_movements) y MariaDB 10.2+ / MySQL 8+.
-- Los aportes y retiros de Capital pasan a una cuenta "CAPITAL"; luego se borra la tabla.
-- =====================================================================

SET NAMES utf8mb4;

-- ── Permiso de "Mi empresa" para quien administra usuarios ──────────
INSERT INTO permissions (slug, name, module, created_at, updated_at)
SELECT 'my-company.edit', 'Editar los datos y la configuración de mi empresa', 'my-company', NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE slug = 'my-company.edit');

INSERT IGNORE INTO role_permission (role_id, permission_id)
SELECT rp.role_id, (SELECT id FROM permissions WHERE slug = 'my-company.edit')
FROM role_permission rp JOIN permissions p ON p.id = rp.permission_id WHERE p.slug = 'users.edit';

-- ── Capital → cuenta CAPITAL (solo si la tabla antigua todavía existe) ──
SET @has := (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'company_capital_entries');

-- 1) Una cuenta CAPITAL por empresa que tenga registros de capital.
SET @sql := IF(@has = 0, 'SELECT 1', "
    INSERT INTO finance_accounts (company_id, name, type, opening_balance, balance, notes, active, created_at, updated_at)
    SELECT DISTINCT c.company_id, 'CAPITAL', 'capital', 0, 0, 'Aportes y retiros del antiguo módulo Capital.', 1, NOW(), NOW()
    FROM company_capital_entries c
    WHERE NOT EXISTS (SELECT 1 FROM finance_accounts a WHERE a.company_id = c.company_id AND a.name = 'CAPITAL' AND a.deleted_at IS NULL)");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 2) Cada aporte / retiro como movimiento, con el saldo acumulado.
SET @sql := IF(@has = 0, 'SELECT 1', "
    INSERT INTO finance_movements (company_id, finance_account_id, type, origin, concept, amount, balance_after, occurred_on, created_by, created_at, updated_at)
    SELECT x.company_id, x.account_id, x.mtype, 'manual', x.concept, x.amount,
           x.start_balance + SUM(x.signed) OVER (PARTITION BY x.company_id ORDER BY x.entry_date, x.id),
           x.entry_date, x.created_by, COALESCE(x.created_at, NOW()), COALESCE(x.updated_at, NOW())
    FROM (
        SELECT c.id, c.company_id, c.entry_date, c.amount, c.created_at, c.updated_at,
               a.id AS account_id, a.balance AS start_balance,
               IF(c.type = 'input', 'income', 'expense') AS mtype,
               IF(c.type = 'input', c.amount, -c.amount) AS signed,
               LEFT(CONCAT(IF(c.type = 'input', 'Aporte de capital', 'Retiro de capital'), IFNULL(CONCAT(' · ', NULLIF(c.description, '')), '')), 255) AS concept,
               (SELECT u.id FROM users u WHERE u.id = c.user_id) AS created_by
        FROM company_capital_entries c
        JOIN finance_accounts a ON a.company_id = c.company_id AND a.name = 'CAPITAL' AND a.deleted_at IS NULL
        WHERE NOT EXISTS (SELECT 1 FROM finance_movements fm WHERE fm.finance_account_id = a.id AND fm.origin = 'manual'
                          AND fm.occurred_on = c.entry_date AND fm.amount = c.amount AND fm.concept LIKE '% de capital%')
    ) x");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 3) Saldo de la cuenta = suma de sus movimientos.
SET @sql := IF(@has = 0, 'SELECT 1', "
    UPDATE finance_accounts a
    JOIN (SELECT finance_account_id, SUM(IF(type = 'income', amount, -amount)) AS total FROM finance_movements GROUP BY finance_account_id) m
      ON m.finance_account_id = a.id
    SET a.balance = m.total, a.updated_at = NOW()
    WHERE a.name = 'CAPITAL' AND a.company_id IN (SELECT company_id FROM company_capital_entries)");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 4) Se borra la tabla antigua.
DROP TABLE IF EXISTS company_capital_entries;

-- ── Permisos capital.* (role_permission y user_permission se borran en cascada) ──
DELETE FROM permissions WHERE module = 'capital';

-- ── Módulo "capital" fuera de los planes (Finanzas lo reemplaza) ────
UPDATE plans
SET features = IF(JSON_SEARCH(features, 'one', 'finance') IS NULL,
                  JSON_ARRAY_APPEND(JSON_REMOVE(features, JSON_UNQUOTE(JSON_SEARCH(features, 'one', 'capital'))), '$', 'finance'),
                  JSON_REMOVE(features, JSON_UNQUOTE(JSON_SEARCH(features, 'one', 'capital')))),
    updated_at = NOW()
WHERE JSON_SEARCH(features, 'one', 'capital') IS NOT NULL;

UPDATE subscriptions
SET features_override = IF(JSON_SEARCH(features_override, 'one', 'finance') IS NULL,
                  JSON_ARRAY_APPEND(JSON_REMOVE(features_override, JSON_UNQUOTE(JSON_SEARCH(features_override, 'one', 'capital'))), '$', 'finance'),
                  JSON_REMOVE(features_override, JSON_UNQUOTE(JSON_SEARCH(features_override, 'one', 'capital')))),
    updated_at = NOW()
WHERE features_override IS NOT NULL AND JSON_SEARCH(features_override, 'one', 'capital') IS NOT NULL;

INSERT INTO migrations (migration, batch)
SELECT '2026_11_23_000001_my_company_and_remove_capital', 7
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_11_23_000001_my_company_and_remove_capital');
