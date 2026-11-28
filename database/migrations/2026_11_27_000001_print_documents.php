<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Impresiones únicas y configurables. El DISEÑO de cada documento está en el código
 * (resources/views/printing); aquí se guarda solo la CONFIGURACIÓN de cada empresa:
 *   print_settings (company_id, document, settings json, body = cláusulas)
 *   document: loan_contract | purchase_contract | sale_contract | receipt
 * Se elimina el módulo anterior de plantillas (document_templates), con respaldo.
 * Santa Ana (o la empresa que ya imprimía con "Santa Cruz") conserva ciudad, moneda y colores.
 * Producción: database/prod-scripts/008_print_documents.sql
 */
return new class extends Migration
{
    /** Texto que estas empresas imprimían en el "Documento privado de compra" (antes escrito en el código). */
    private const LEGACY_LOAN_BODY = <<<'HTML'
<p>Conste por el presente Documento Privado, que al solo reconocimiento de firma y rúbricas podrá ser elevado a instrumento público, suscrito al tenor de las siguientes cláusulas:</p>
<p><strong>PRIMERA.-</strong> Yo <strong>{{cliente_nombre}}</strong> con C.I. {{cliente_cedula}}, domicilio: {{cliente_direccion}}, telf.: {{cliente_telefono}}. En la fecha, declaro ser único y exclusivo propietario de las joyas y/o artículos que describo a continuación:</p>
<p>{{tabla_prenda}}</p>
<p><strong>SEGUNDA.- Transferencia de derechos.-</strong> Al presente por así convenir a mis intereses, al mandato del <strong>Art. 105 del Código Civil</strong>, de mi libre y espontánea voluntad, sin que medie violencia, error ni dolo de ninguna naturaleza que pueda invalidar mi consentimiento, transfiero bajo la modalidad de compra con Pacto de Rescate y enajenación perpetua de los bienes especificados en la cláusula anterior por el precio libremente convenido y pactado de: <strong>{{recojo_monto}}</strong> ({{recojo_monto_letras}}).</p>
<p><strong>TERCERA.-</strong> Por común acuerdo de partes, se conviene que el presente contrato de venta se sujeta a la modalidad de venta con pacto de rescate, con sujeción a lo determinado en el <strong>Art. 641 del Código Civil</strong>, por lo que <strong>el vendedor puede recuperar el derecho propietario de los bienes en el término máximo de {{plazo_dias}} días, plazo a partir de la fecha de suscripción del presente contrato</strong>. Vencido el mismo, el comprador no tendrá ninguna obligación de devolución, ya que por el solo vencimiento del término se formaliza y convalida la venta sin ningún reclamo posterior.</p>
<p><strong>CUARTA.-</strong> Nosotros <strong>{{empresa_nombre}}</strong> en calidad de comprador y el(la) señor(a) <strong>{{cliente_nombre}}</strong> en calidad de vendedor(a), damos nuestra conformidad con todas y cada una de las cláusulas que anteceden por el resultado de lo pactado y por convenir a nuestros intereses.</p>
[si:cuotas]<p><strong>PLAN DE PAGOS</strong></p><p>{{plan_de_pagos}}</p>[/si]
HTML;

    public function up(): void
    {
        if (!Schema::hasTable('print_settings')) {
            Schema::create('print_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('document', 30);
                $table->json('settings')->nullable();
                $table->longText('body')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['company_id', 'document']);
            });
        }

        // Cláusulas propias de UN préstamo (si se personaliza su contrato). "content" queda como versión anterior.
        if (!Schema::hasColumn('loan_contracts', 'body')) {
            Schema::table('loan_contracts', function (Blueprint $table) {
                $table->longText('body')->nullable()->after('content');
            });
        }

        // Las empresas que ya tenían plantillas conservan lo que imprimían: ciudad, moneda y color verde.
        if (Schema::hasTable('document_templates')) {
            $now = now();
            $companies = DB::table('document_templates')->whereNotNull('company_id')->distinct()->pluck('company_id');
            foreach ($companies as $companyId) {
                DB::table('print_settings')->insertOrIgnore([
                    'company_id' => $companyId,
                    'document' => 'loan_contract',
                    'settings' => json_encode([
                        'title' => 'DOCUMENTO PRIVADO DE COMPRA',
                        'city' => 'Santa Cruz',
                        'currency_words' => 'BOLIVIANOS',
                        'accent_color' => '#006600',
                        'signature_company' => 'PRESTAMOS “{{empresa_nombre}}”',
                    ], JSON_UNESCAPED_UNICODE),
                    'body' => self::LEGACY_LOAN_BODY,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('print_settings')->insertOrIgnore([
                    'company_id' => $companyId,
                    'document' => 'purchase_contract',
                    'settings' => json_encode([
                        'city' => 'Santa Cruz',
                        'currency_words' => 'BOLIVIANOS',
                        'accent_color' => '#006600',
                    ], JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Respaldo del módulo anterior antes de borrarlo.
            if (!Schema::hasTable('document_templates_backup')) {
                DB::statement('CREATE TABLE document_templates_backup AS SELECT * FROM document_templates');
            }
            Schema::drop('document_templates');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('print_settings');
    }
};
