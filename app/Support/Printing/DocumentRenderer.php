<?php

namespace App\Support\Printing;

use App\Models\Company;
use App\Models\Loan;
use App\Models\Purchase;
use App\Models\Sale;
use App\Support\HtmlSanitizer;

/**
 * Arma el HTML de un documento: configuración de la empresa + datos + diseño único (printing/*).
 *
 * Seguridad: el texto de la empresa se sanea (HtmlSanitizer) ANTES de reemplazar; cada valor de
 * variable se escapa con e(); los bloques (tablas) son HTML generado por el sistema.
 */
final class DocumentRenderer
{
    /** Reemplaza [si:clave]…[/si], bloques {{tabla}} y variables {{clave}} en el cuerpo editable. */
    public static function body(string $body, array $vars, array $blocks = [], array $conditions = []): string
    {
        // Mayúsculas o minúsculas da igual: el sistema pone en MAYÚSCULAS lo que se escribe.
        $body = preg_replace_callback('/\[si:([a-z_]+)\](.*?)\[\/si\]/siu', function ($m) use ($conditions) {
            return !empty($conditions[strtolower($m[1])]) ? $m[2] : '';
        }, $body);

        $body = HtmlSanitizer::clean($body);

        foreach ($blocks as $key => $html) {
            // El editor suele envolver la variable en un párrafo: el bloque lo reemplaza completo.
            $pattern = '\{\{\s*' . preg_quote($key, '/') . '\s*\}\}';
            $body = preg_replace_callback('/<p[^>]*>\s*' . $pattern . '\s*<\/p>|' . $pattern . '/iu', fn () => $html, $body);
        }

        return self::text($body, $vars);
    }

    /** Reemplaza variables en un texto (valores escapados). Las desconocidas quedan como están. */
    public static function text(string $text, array $vars): string
    {
        return preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/iu', function ($m) use ($vars) {
            $key = strtolower($m[1]);

            return array_key_exists($key, $vars) ? e((string) $vars[$key]) : $m[0];
        }, $text);
    }

    /**
     * Contrato (préstamo, compra o venta a crédito) listo para mostrar.
     *
     * @param  string|null  $bodyOverride  cuerpo propio (contrato personalizado de un préstamo o vista previa)
     */
    public static function contract(string $document, Loan|Purchase|Sale $model, Company $company, ?string $size = null,
        ?array $settingsOverride = null, ?string $bodyOverride = null): array
    {
        $config = PrintSettings::for($company, $document);
        $settings = $settingsOverride ? array_replace($config['settings'], $settingsOverride) : $config['settings'];

        $data = match ($document) {
            'loan_contract' => DocumentData::loanContract($model, $settings),
            'purchase_contract' => DocumentData::purchaseContract($model, $settings),
            'sale_contract' => DocumentData::saleContract($model, $settings),
        };

        $body = self::body($bodyOverride ?? (string) $config['body'], $data['vars'], $data['blocks'], $data['conditions']);

        return [
            'document' => $document,
            'company' => $company,
            'settings' => $settings,
            'size' => PrintSettings::size($size, $settings),
            'title' => self::text(e((string) ($settings['title'] ?? '')), $data['vars']),
            'number' => $data['number'],
            'html' => $body,
            'vars' => $data['vars'],
            'signatures' => $data['signatures'],
            'signatureClient' => self::text(e((string) ($settings['signature_client'] ?? '')), $data['vars']),
            'signatureCompany' => self::text(e((string) ($settings['signature_company'] ?? '')), $data['vars']),
            'place' => trim(($settings['city'] ?? '') !== '' ? $settings['city'] . ', ' . DocumentData::longDate($data['date']) : DocumentData::longDate($data['date'])),
        ];
    }

    /** Logo de la empresa como data URI (funciona igual en el navegador y en el PDF); null si no hay archivo. */
    public static function logo(Company $company): ?string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        if ($company->hasCustomLogo()) {
            $mime = $disk->mimeType($company->logo) ?: 'image/png';

            return 'data:' . $mime . ';base64,' . base64_encode($disk->get($company->logo));
        }
        $default = public_path('brand/icon-192.png');

        return is_file($default) ? 'data:image/png;base64,' . base64_encode(file_get_contents($default)) : null;
    }

    /** Recibo único listo para mostrar. */
    public static function receipt(string $type, int $id, Company $company, ?string $size = null): array
    {
        $config = PrintSettings::for($company, 'receipt');
        $data = DocumentData::receipt($type, $id, $company);

        return $data + [
            'settings' => $config['settings'],
            'size' => PrintSettings::size($size, $config['settings']),
        ];
    }
}
