<?php

namespace App\Support\Printing;

use App\Models\Company;
use App\Models\PrintSetting;

/**
 * Configuración efectiva de un documento para una empresa: lo que guardó la empresa
 * (print_settings) sobre los valores por defecto del código (config/printing.php).
 */
final class PrintSettings
{
    public const DOCUMENTS = ['loan_contract', 'purchase_contract', 'sale_contract', 'receipt'];

    /** @return array{settings: array, body: ?string, customized: bool} */
    public static function for(?Company $company, string $document): array
    {
        $defaults = config("printing.documents.$document");
        abort_unless($defaults, 404);

        $row = $company
            ? PrintSetting::forCompany($company->id)->where('document', $document)->first()
            : null;

        $settings = array_replace($defaults['settings'], array_filter(
            (array) ($row?->settings ?? []),
            fn ($v) => $v !== null,
        ));
        $settings['notes'] = array_values(array_filter((array) ($settings['notes'] ?? []), fn ($n) => trim((string) $n) !== ''));
        if (!array_key_exists($settings['default_size'] ?? '', config('printing.sizes'))) {
            $settings['default_size'] = $defaults['settings']['default_size'];
        }

        return [
            'settings' => $settings,
            'body' => $row?->body !== null && trim((string) $row->body) !== '' ? $row->body : $defaults['body'],
            'customized' => $row?->body !== null && trim((string) $row->body) !== '',
        ];
    }

    public static function defaultBody(string $document): ?string
    {
        return config("printing.documents.$document.body");
    }

    /** Documentos que la empresa puede usar según los módulos de su plan. */
    public static function available(?Company $company): array
    {
        return array_values(array_filter(self::DOCUMENTS, function ($doc) use ($company) {
            $features = config("printing.documents.$doc.features", []);

            return $features === [] || !$company || $company->planAllows(...$features);
        }));
    }

    public static function size(?string $requested, array $settings): string
    {
        return array_key_exists((string) $requested, config('printing.sizes')) ? $requested : $settings['default_size'];
    }
}
