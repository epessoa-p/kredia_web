-- =====================================================================
-- 006 · Finanzas: cuentas, extracto, proveedores y gastos
-- Reejecutable. Equivale a la migración:
--   2026_11_21_000001_finance_accounts_expenses
-- Requiere 004 (tabla expense_types) y MariaDB 10.2+ / MySQL 8+ (usa ROW_NUMBER).
-- =====================================================================

SET NAMES utf8mb4;

-- ── Cuentas (tesorería) ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS finance_accounts (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id       BIGINT UNSIGNED NOT NULL,
    branch_id        BIGINT UNSIGNED NULL,
    name             VARCHAR(100) NOT NULL,
    type             VARCHAR(20) NOT NULL DEFAULT 'banco',
    bank_name        VARCHAR(100) NULL,
    account_number   VARCHAR(60) NULL,
    opening_balance  DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    balance          DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    notes            VARCHAR(500) NULL,
    active           TINYINT(1) NOT NULL DEFAULT 1,
    created_at       TIMESTAMP NULL,
    updated_at       TIMESTAMP NULL,
    deleted_at       TIMESTAMP NULL,
    KEY finance_accounts_branch_id_foreign (branch_id),
    KEY finance_accounts_company_id_active_index (company_id, active),
    CONSTRAINT finance_accounts_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL,
    CONSTRAINT finance_accounts_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_movements (
    id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id            BIGINT UNSIGNED NOT NULL,
    finance_account_id    BIGINT UNSIGNED NOT NULL,
    type                  ENUM('income','expense') NOT NULL,
    origin                VARCHAR(20) NOT NULL DEFAULT 'manual',
    concept               VARCHAR(255) NOT NULL,
    amount                DECIMAL(15,2) NOT NULL,
    balance_after         DECIMAL(15,2) NOT NULL,
    occurred_on           DATE NOT NULL,
    reference             VARCHAR(100) NULL,
    transfer_movement_id  BIGINT UNSIGNED NULL,
    cancels_movement_id   BIGINT UNSIGNED NULL,
    created_by            BIGINT UNSIGNED NULL,
    cancelled_at          TIMESTAMP NULL,
    cancelled_by          BIGINT UNSIGNED NULL,
    created_at            TIMESTAMP NULL,
    updated_at            TIMESTAMP NULL,
    KEY finance_movements_company_id_foreign (company_id),
    KEY finance_movements_created_by_foreign (created_by),
    KEY finance_movements_cancelled_by_foreign (cancelled_by),
    KEY finance_movements_finance_account_id_occurred_on_index (finance_account_id, occurred_on),
    CONSTRAINT finance_movements_cancelled_by_foreign FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT finance_movements_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT finance_movements_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT finance_movements_finance_account_id_foreign FOREIGN KEY (finance_account_id) REFERENCES finance_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Categoría de gasto: a quién se paga y si es servicio básico ─────
ALTER TABLE expense_types MODIFY category VARCHAR(30) NOT NULL DEFAULT 'operating_expense';

SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'expense_types' AND column_name = 'payee');
SET @sql := IF(@c = 0, "ALTER TABLE expense_types ADD COLUMN payee VARCHAR(10) NOT NULL DEFAULT 'none' AFTER category", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'expense_types' AND column_name = 'recurring');
SET @sql := IF(@c = 0, 'ALTER TABLE expense_types ADD COLUMN recurring TINYINT(1) NOT NULL DEFAULT 0 AFTER payee', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'expense_types' AND column_name = 'frequency');
SET @sql := IF(@c = 0, 'ALTER TABLE expense_types ADD COLUMN frequency VARCHAR(10) NULL AFTER recurring', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Los "servicios" que ya existían pasan a ser servicios básicos mensuales.
UPDATE expense_types SET recurring = 1, frequency = 'monthly' WHERE category = 'service_expense' AND recurring = 0;

-- Categorías nuevas para todas las empresas (no duplica: índice único empresa+nombre).
INSERT IGNORE INTO expense_types (company_id, name, category, payee, recurring, frequency, icon, active, sort_order, created_at, updated_at)
SELECT c.id, t.name, t.category, t.payee, 0, NULL, t.icon, 1, t.sort_order, NOW(), NOW()
FROM companies c
CROSS JOIN (
    SELECT 'PAGO A PROVEEDORES' name, 'operating_expense' category, 'supplier' payee, 'bi-truck' icon, 14 sort_order UNION ALL
    SELECT 'PAGO A PERSONAL', 'staff_payment', 'staff', 'bi-person-badge', 15
) t;

-- ── Proveedores ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS suppliers (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id    BIGINT UNSIGNED NOT NULL,
    name          VARCHAR(150) NOT NULL,
    tax_id        VARCHAR(30) NULL,
    contact_name  VARCHAR(100) NULL,
    phone         VARCHAR(30) NULL,
    email         VARCHAR(150) NULL,
    address       VARCHAR(255) NULL,
    notes         VARCHAR(500) NULL,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP NULL,
    updated_at    TIMESTAMP NULL,
    deleted_at    TIMESTAMP NULL,
    KEY suppliers_company_id_name_index (company_id, name),
    CONSTRAINT suppliers_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Gastos ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS expenses (
    id                        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id                BIGINT UNSIGNED NOT NULL,
    branch_id                 BIGINT UNSIGNED NULL,
    sequence                  INT UNSIGNED NOT NULL,
    number                    VARCHAR(20) NOT NULL,
    expense_type_id           BIGINT UNSIGNED NOT NULL,
    supplier_id               BIGINT UNSIGNED NULL,
    personal_id               BIGINT UNSIGNED NULL,
    description               VARCHAR(255) NOT NULL,
    amount                    DECIMAL(15,2) NOT NULL,
    spent_on                  DATE NOT NULL,
    reference                 VARCHAR(100) NULL,
    notes                     VARCHAR(500) NULL,
    source                    ENUM('account','cash') NOT NULL,
    finance_account_id        BIGINT UNSIGNED NULL,
    finance_movement_id       BIGINT UNSIGNED NULL,
    cash_register_session_id  BIGINT UNSIGNED NULL,
    cash_movement_id          BIGINT UNSIGNED NULL,
    status                    ENUM('registered','cancelled') NOT NULL DEFAULT 'registered',
    cancelled_at              TIMESTAMP NULL,
    cancelled_by              BIGINT UNSIGNED NULL,
    cancel_reason             VARCHAR(255) NULL,
    created_by                BIGINT UNSIGNED NULL,
    created_at                TIMESTAMP NULL,
    updated_at                TIMESTAMP NULL,
    KEY expenses_branch_id_foreign (branch_id),
    KEY expenses_expense_type_id_foreign (expense_type_id),
    KEY expenses_supplier_id_foreign (supplier_id),
    KEY expenses_personal_id_foreign (personal_id),
    KEY expenses_finance_account_id_foreign (finance_account_id),
    KEY expenses_finance_movement_id_foreign (finance_movement_id),
    KEY expenses_cash_register_session_id_foreign (cash_register_session_id),
    KEY expenses_cash_movement_id_foreign (cash_movement_id),
    KEY expenses_cancelled_by_foreign (cancelled_by),
    KEY expenses_created_by_foreign (created_by),
    KEY expenses_company_id_spent_on_index (company_id, spent_on),
    KEY expenses_company_id_branch_id_sequence_index (company_id, branch_id, sequence),
    CONSTRAINT expenses_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL,
    CONSTRAINT expenses_cancelled_by_foreign FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT expenses_cash_movement_id_foreign FOREIGN KEY (cash_movement_id) REFERENCES cash_movements(id) ON DELETE SET NULL,
    CONSTRAINT expenses_cash_register_session_id_foreign FOREIGN KEY (cash_register_session_id) REFERENCES cash_register_sessions(id) ON DELETE SET NULL,
    CONSTRAINT expenses_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT expenses_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT expenses_expense_type_id_foreign FOREIGN KEY (expense_type_id) REFERENCES expense_types(id),
    CONSTRAINT expenses_finance_account_id_foreign FOREIGN KEY (finance_account_id) REFERENCES finance_accounts(id) ON DELETE SET NULL,
    CONSTRAINT expenses_finance_movement_id_foreign FOREIGN KEY (finance_movement_id) REFERENCES finance_movements(id) ON DELETE SET NULL,
    CONSTRAINT expenses_personal_id_foreign FOREIGN KEY (personal_id) REFERENCES personals(id) ON DELETE SET NULL,
    CONSTRAINT expenses_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Copia a "expenses" los gastos de caja anteriores (solo los que aún no están) ──
-- Numeración G-000001 por empresa y sucursal, en orden de fecha, continuando la que ya exista.
INSERT INTO expenses (company_id, branch_id, sequence, number, expense_type_id, personal_id, description, amount,
                      spent_on, source, cash_register_session_id, cash_movement_id, status, created_by, created_at, updated_at)
SELECT x.company_id, x.branch_id, x.base + x.rn, CONCAT('G-', LPAD(x.base + x.rn, 6, '0')), x.type_id, x.personal_id,
       x.description, x.amount, x.spent_on, 'cash', x.session_id, x.id, 'registered', x.user_id, x.created_at, x.updated_at
FROM (
    SELECT m.id, m.company_id, r.branch_id, m.amount, DATE(m.movement_date) AS spent_on,
           m.cash_register_session_id AS session_id, m.user_id, m.created_at, m.updated_at,
           LEFT(COALESCE(NULLIF(m.description, ''), 'Gasto de caja'), 255) AS description,
           IF(m.reference_type = 'App\\Models\\Personal', (SELECT p.id FROM personals p WHERE p.id = m.reference_id), NULL) AS personal_id,
           COALESCE(m.expense_type_id, (SELECT et.id FROM expense_types et WHERE et.company_id = m.company_id
                    AND et.name = IF(m.category = 'staff_payment', 'PAGO A PERSONAL', 'OTROS GASTOS') LIMIT 1)) AS type_id,
           (SELECT COALESCE(MAX(e2.sequence), 0) FROM expenses e2 WHERE e2.company_id = m.company_id AND e2.branch_id <=> r.branch_id) AS base,
           ROW_NUMBER() OVER (PARTITION BY m.company_id, r.branch_id ORDER BY m.movement_date, m.id) AS rn
    FROM cash_movements m
    JOIN cash_registers r ON r.id = m.cash_register_id
    LEFT JOIN expenses e ON e.cash_movement_id = m.id
    WHERE e.id IS NULL
      AND m.type = 'expense'
      AND m.category IN ('service_expense', 'staff_payment', 'operating_expense')
) x
WHERE x.type_id IS NOT NULL;

-- ── Permisos ────────────────────────────────────────────────────────
INSERT INTO permissions (slug, name, module, created_at, updated_at)
SELECT p.slug, p.name, SUBSTRING_INDEX(p.slug, '.', 1), NOW(), NOW()
FROM (
    SELECT 'accounts.view' slug, 'Ver cuentas' name UNION ALL
    SELECT 'accounts.create', 'Crear cuentas' UNION ALL
    SELECT 'accounts.edit', 'Editar cuentas' UNION ALL
    SELECT 'accounts.delete', 'Eliminar cuentas' UNION ALL
    SELECT 'account-movements.create', 'Registrar ingresos, egresos y transferencias en cuentas' UNION ALL
    SELECT 'account-movements.delete', 'Anular movimientos de cuentas' UNION ALL
    SELECT 'expenses.view', 'Ver gastos' UNION ALL
    SELECT 'expenses.create', 'Registrar gastos' UNION ALL
    SELECT 'expenses.delete', 'Anular gastos' UNION ALL
    SELECT 'expense-categories.view', 'Ver categorías de gasto' UNION ALL
    SELECT 'expense-categories.create', 'Crear categorías de gasto' UNION ALL
    SELECT 'expense-categories.edit', 'Editar categorías de gasto' UNION ALL
    SELECT 'expense-categories.delete', 'Eliminar categorías de gasto' UNION ALL
    SELECT 'suppliers.view', 'Ver proveedores' UNION ALL
    SELECT 'suppliers.create', 'Crear proveedores' UNION ALL
    SELECT 'suppliers.edit', 'Editar proveedores' UNION ALL
    SELECT 'suppliers.delete', 'Eliminar proveedores'
) p
WHERE NOT EXISTS (SELECT 1 FROM permissions x WHERE x.slug = p.slug);

-- Quien administra cajas recibe todo Finanzas.
INSERT IGNORE INTO role_permission (role_id, permission_id)
SELECT rp.role_id, np.id
FROM role_permission rp
JOIN permissions p ON p.id = rp.permission_id AND p.slug = 'cash-registers.edit'
JOIN permissions np ON np.module IN ('accounts', 'account-movements', 'expenses', 'expense-categories', 'suppliers');

-- Quien registra gastos de caja puede ver y registrar gastos.
INSERT IGNORE INTO role_permission (role_id, permission_id)
SELECT rp.role_id, np.id
FROM role_permission rp
JOIN permissions p ON p.id = rp.permission_id AND p.slug = 'cash-registers.expense'
JOIN permissions np ON np.slug IN ('expenses.view', 'expenses.create');

-- ── Módulo de plan "finance" (cuentas y proveedores) en Pro y Empresa ──
UPDATE plans SET features = JSON_ARRAY_APPEND(features, '$', 'finance'), updated_at = NOW()
WHERE slug IN ('pro', 'empresa') AND JSON_SEARCH(features, 'one', 'finance') IS NULL;

INSERT INTO migrations (migration, batch)
SELECT '2026_11_21_000001_finance_accounts_expenses', 6
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_11_21_000001_finance_accounts_expenses');
