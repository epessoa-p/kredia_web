-- =====================================================================
-- 005 · Recordatorios de pago por WhatsApp
-- Reejecutable. Equivale a la migración 2026_11_20_000004_whatsapp_notifications
-- =====================================================================

SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'companies' AND column_name = 'whatsapp_settings');
SET @sql := IF(@c = 0, 'ALTER TABLE companies ADD COLUMN whatsapp_settings TEXT NULL AFTER max_interest_rate', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS notification_logs (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id   BIGINT UNSIGNED NOT NULL,
    client_id    BIGINT UNSIGNED NULL,
    loan_id      BIGINT UNSIGNED NULL,
    channel      VARCHAR(20) NOT NULL DEFAULT 'whatsapp',
    type         VARCHAR(30) NOT NULL,
    reference    VARCHAR(60) NULL,
    phone        VARCHAR(30) NULL,
    message      TEXT NULL,
    status       ENUM('sent','failed','skipped') NOT NULL DEFAULT 'sent',
    provider_id  VARCHAR(120) NULL,
    error        VARCHAR(500) NULL,
    sent_on      DATE NOT NULL,
    created_at   TIMESTAMP NULL,
    updated_at   TIMESTAMP NULL,
    UNIQUE KEY notification_logs_once_per_day (company_id, channel, type, reference, sent_on),
    KEY notification_logs_company_id_sent_on_index (company_id, sent_on),
    CONSTRAINT notification_logs_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT notification_logs_client_id_foreign FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    CONSTRAINT notification_logs_loan_id_foreign FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, name, module, created_at, updated_at)
SELECT 'notifications.manage', 'Configurar recordatorios por WhatsApp', 'notifications', NOW(), NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE slug = 'notifications.manage');

INSERT IGNORE INTO role_permission (role_id, permission_id)
SELECT rp.role_id, (SELECT id FROM permissions WHERE slug = 'notifications.manage')
FROM role_permission rp JOIN permissions p ON p.id = rp.permission_id WHERE p.slug = 'users.edit';

INSERT INTO migrations (migration, batch)
SELECT '2026_11_20_000004_whatsapp_notifications', 4 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_11_20_000004_whatsapp_notifications');
