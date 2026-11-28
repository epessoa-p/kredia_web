-- =====================================================================
-- 008 · Impresiones únicas y configurables (contratos y recibos)
-- Reejecutable. Equivale a la migración:
--   2026_11_27_000001_print_documents
-- El DISEÑO de cada documento está en el código; aquí solo la configuración por empresa.
-- Se elimina el módulo anterior de plantillas (document_templates) dejando un respaldo
-- en document_templates_backup.
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS print_settings (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id  BIGINT UNSIGNED NOT NULL,
    document    VARCHAR(30) NOT NULL,
    settings    LONGTEXT NULL CHECK (json_valid(settings)),
    body        LONGTEXT NULL,
    updated_by  BIGINT UNSIGNED NULL,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    UNIQUE KEY print_settings_company_id_document_unique (company_id, document),
    KEY print_settings_updated_by_foreign (updated_by),
    CONSTRAINT print_settings_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT print_settings_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Texto propio de UN préstamo (contrato personalizado). "content" queda como versión anterior.
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'loan_contracts' AND column_name = 'body');
SET @sql := IF(@c = 0, 'ALTER TABLE loan_contracts ADD COLUMN body LONGTEXT NULL AFTER content', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Las empresas que ya tenían plantillas conservan lo que imprimían (texto, ciudad, moneda y color).
SET @has := (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'document_templates');
SET @body := '<p>Conste por el presente Documento Privado, que al solo reconocimiento de firma y rúbricas podrá ser elevado a instrumento público, suscrito al tenor de las siguientes cláusulas:</p>
<p><strong>PRIMERA.-</strong> Yo <strong>{{cliente_nombre}}</strong> con C.I. {{cliente_cedula}}, domicilio: {{cliente_direccion}}, telf.: {{cliente_telefono}}. En la fecha, declaro ser único y exclusivo propietario de las joyas y/o artículos que describo a continuación:</p>
<p>{{tabla_prenda}}</p>
<p><strong>SEGUNDA.- Transferencia de derechos.-</strong> Al presente por así convenir a mis intereses, al mandato del <strong>Art. 105 del Código Civil</strong>, de mi libre y espontánea voluntad, sin que medie violencia, error ni dolo de ninguna naturaleza que pueda invalidar mi consentimiento, transfiero bajo la modalidad de compra con Pacto de Rescate y enajenación perpetua de los bienes especificados en la cláusula anterior por el precio libremente convenido y pactado de: <strong>{{recojo_monto}}</strong> ({{recojo_monto_letras}}).</p>
<p><strong>TERCERA.-</strong> Por común acuerdo de partes, se conviene que el presente contrato de venta se sujeta a la modalidad de venta con pacto de rescate, con sujeción a lo determinado en el <strong>Art. 641 del Código Civil</strong>, por lo que <strong>el vendedor puede recuperar el derecho propietario de los bienes en el término máximo de {{plazo_dias}} días, plazo a partir de la fecha de suscripción del presente contrato</strong>. Vencido el mismo, el comprador no tendrá ninguna obligación de devolución, ya que por el solo vencimiento del término se formaliza y convalida la venta sin ningún reclamo posterior.</p>
<p><strong>CUARTA.-</strong> Nosotros <strong>{{empresa_nombre}}</strong> en calidad de comprador y el(la) señor(a) <strong>{{cliente_nombre}}</strong> en calidad de vendedor(a), damos nuestra conformidad con todas y cada una de las cláusulas que anteceden por el resultado de lo pactado y por convenir a nuestros intereses.</p>
[si:cuotas]<p><strong>PLAN DE PAGOS</strong></p><p>{{plan_de_pagos}}</p>[/si]';

SET @sql := IF(@has = 0, 'SELECT ?, ?', CONCAT(
    "INSERT IGNORE INTO print_settings (company_id, document, settings, body, created_at, updated_at) ",
    "SELECT DISTINCT company_id, 'loan_contract', ?, ?, NOW(), NOW() FROM document_templates WHERE company_id IS NOT NULL"));
PREPARE s FROM @sql;
SET @loan_settings := '{"title":"DOCUMENTO PRIVADO DE COMPRA","city":"Santa Cruz","currency_words":"BOLIVIANOS","accent_color":"#006600","signature_company":"PRESTAMOS “{{empresa_nombre}}”"}';
EXECUTE s USING @loan_settings, @body;
DEALLOCATE PREPARE s;

SET @sql := IF(@has = 0, 'SELECT ?', CONCAT(
    "INSERT IGNORE INTO print_settings (company_id, document, settings, created_at, updated_at) ",
    "SELECT DISTINCT company_id, 'purchase_contract', ?, NOW(), NOW() FROM document_templates WHERE company_id IS NOT NULL"));
PREPARE s FROM @sql;
SET @purchase_settings := '{"city":"Santa Cruz","currency_words":"BOLIVIANOS","accent_color":"#006600"}';
EXECUTE s USING @purchase_settings;
DEALLOCATE PREPARE s;

-- Respaldo y eliminación del módulo anterior.
SET @bk := (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'document_templates_backup');
SET @sql := IF(@has = 1 AND @bk = 0, 'CREATE TABLE document_templates_backup AS SELECT * FROM document_templates', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
DROP TABLE IF EXISTS document_templates;

INSERT INTO migrations (migration, batch)
SELECT '2026_11_27_000001_print_documents', 8
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_11_27_000001_print_documents');
