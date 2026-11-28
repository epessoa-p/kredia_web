<?php

namespace App\Services\Notifications;

use App\Models\Company;
use Illuminate\Support\Facades\Http;

/**
 * Envío por WhatsApp Cloud API (Meta) con la cuenta de WhatsApp Business de CADA empresa.
 *
 * Meta exige PLANTILLAS aprobadas para escribir primero a un cliente. La plantilla sugerida
 * (categoría "Utilidad", idioma español) tiene 4 variables:
 *   {{1}} nombre del cliente · {{2}} monto · {{3}} fecha · {{4}} nombre de la empresa
 *
 * También arma enlaces "click to chat" (wa.me) que no necesitan ninguna configuración.
 */
class WhatsAppService
{
    public const GRAPH_URL = 'https://graph.facebook.com/v21.0';

    public const DEFAULTS = [
        'enabled' => false,
        'phone_number_id' => '',
        'access_token' => '',
        'template_due' => 'recordatorio_pago',
        'template_overdue' => 'recordatorio_atraso',
        'template_language' => 'es',
        'country_code' => '591',
        'remind_due_tomorrow' => true,
        'remind_due_today' => true,
        'remind_overdue' => true,
        'overdue_every_days' => 3,
    ];

    /** Configuración de la empresa con valores por defecto. */
    public function settings(Company $company): array
    {
        return array_merge(self::DEFAULTS, $company->whatsapp_settings ?? []);
    }

    public function isConfigured(Company $company): bool
    {
        $s = $this->settings($company);

        return (bool) $s['enabled'] && $s['phone_number_id'] !== '' && $s['access_token'] !== '';
    }

    /** Teléfono en formato internacional sin "+" (ej. 59177317663). null si no es válido. */
    public function normalizePhone(?string $phone, string $countryCode = '591'): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || strlen($digits) < 7) {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (!str_starts_with($digits, $countryCode) || strlen($digits) <= 8) {
            $digits = $countryCode . ltrim($digits, '0');
        }

        return $digits;
    }

    /** Enlace para abrir el chat con el mensaje ya escrito (no necesita API ni configuración). */
    public function chatLink(?string $phone, string $message, string $countryCode = '591'): ?string
    {
        $number = $this->normalizePhone($phone, $countryCode);

        return $number ? 'https://wa.me/' . $number . '?text=' . rawurlencode($message) : null;
    }

    /**
     * Envía una plantilla. Devuelve ['ok' => bool, 'id' => ?string, 'error' => ?string].
     *
     * @param string[] $params variables {{1}}, {{2}}… de la plantilla
     */
    public function sendTemplate(Company $company, string $phone, string $template, array $params): array
    {
        $s = $this->settings($company);
        $to = $this->normalizePhone($phone, (string) $s['country_code']);
        if (!$to) {
            return ['ok' => false, 'id' => null, 'error' => 'Teléfono no válido.'];
        }

        try {
            $response = Http::withToken($s['access_token'])
                ->timeout(15)
                ->post(self::GRAPH_URL . '/' . $s['phone_number_id'] . '/messages', [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'template',
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => $s['template_language']],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], $params),
                        ]],
                    ],
                ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'id' => null, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }

        if ($response->successful()) {
            return ['ok' => true, 'id' => $response->json('messages.0.id'), 'error' => null];
        }

        return ['ok' => false, 'id' => null, 'error' => mb_substr((string) ($response->json('error.message') ?? $response->body()), 0, 300)];
    }
}
