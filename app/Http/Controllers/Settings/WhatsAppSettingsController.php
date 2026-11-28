<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Services\Notifications\PaymentReminderService;
use App\Services\Notifications\WhatsAppService;
use Illuminate\Http\Request;

/** Configuración de los recordatorios por WhatsApp de la empresa (permiso notifications.manage). */
class WhatsAppSettingsController extends Controller
{
    public function __construct(private WhatsAppService $whatsapp, private PaymentReminderService $reminders)
    {
    }

    public function edit()
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 403);

        $settings = $this->whatsapp->settings($company);

        return view('settings.whatsapp', [
            'company' => $company,
            'settings' => $settings,
            'hasToken' => $settings['access_token'] !== '',
            'configured' => $this->whatsapp->isConfigured($company),
            'pendingCount' => $this->reminders->pending($company)->count(),
            'logs' => NotificationLog::with('client:id,name')->latest('id')->limit(30)->get(),
            'sampleDue' => $this->reminders->preview('due_tomorrow', ['Juan Pérez', 'Bs 150.00', today()->addDay()->format('d/m/Y'), $company->name]),
            'sampleOverdue' => $this->reminders->preview('overdue', ['Juan Pérez', 'Bs 150.00', today()->subDays(3)->format('d/m/Y'), $company->name]),
        ]);
    }

    public function update(Request $request)
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 403);

        $v = $request->validate([
            'phone_number_id' => 'nullable|string|max:64',
            'access_token' => 'nullable|string|max:1000',
            'template_due' => 'required|string|max:100|regex:/^[a-z0-9_]+$/',
            'template_overdue' => 'required|string|max:100|regex:/^[a-z0-9_]+$/',
            'template_language' => 'required|string|max:10',
            'country_code' => 'required|digits_between:1,4',
            'overdue_every_days' => 'required|integer|min:1|max:30',
        ], [
            'template_due.regex' => 'El nombre de la plantilla solo admite minúsculas, números y guion bajo.',
            'template_overdue.regex' => 'El nombre de la plantilla solo admite minúsculas, números y guion bajo.',
        ]);

        $current = $this->whatsapp->settings($company);
        $company->whatsapp_settings = array_merge($current, $v, [
            'enabled' => $request->boolean('enabled'),
            'remind_due_tomorrow' => $request->boolean('remind_due_tomorrow'),
            'remind_due_today' => $request->boolean('remind_due_today'),
            'remind_overdue' => $request->boolean('remind_overdue'),
            // El token solo se reemplaza si se escribe uno nuevo (no se muestra en pantalla).
            'access_token' => trim((string) ($v['access_token'] ?? '')) !== '' ? trim($v['access_token']) : $current['access_token'],
        ]);
        $company->save();

        return back()->with('success', 'Configuración de WhatsApp guardada.');
    }

    /** Envía una plantilla de prueba al número indicado. */
    public function test(Request $request)
    {
        $company = auth()->user()->getCurrentCompany();
        $v = $request->validate(['test_phone' => 'required|string|max:30']);

        if (!$this->whatsapp->isConfigured($company)) {
            return back()->withErrors(['error' => 'Primero activa WhatsApp y guarda el Phone Number ID y el token.']);
        }

        $s = $this->whatsapp->settings($company);
        $result = $this->whatsapp->sendTemplate($company, $v['test_phone'], $s['template_due'],
            ['Cliente de prueba', 'Bs 100.00', today()->addDay()->format('d/m/Y'), $company->name]);

        NotificationLog::create([
            'company_id' => $company->id, 'channel' => 'whatsapp', 'type' => 'test', 'reference' => 'test:' . now()->timestamp,
            'phone' => $this->whatsapp->normalizePhone($v['test_phone'], (string) $s['country_code']),
            'status' => $result['ok'] ? 'sent' : 'failed', 'provider_id' => $result['id'], 'error' => $result['error'],
            'message' => 'Mensaje de prueba', 'sent_on' => today(),
        ]);

        return $result['ok']
            ? back()->with('success', 'Mensaje de prueba enviado. Revisa el WhatsApp de ese número.')
            : back()->withErrors(['error' => 'WhatsApp rechazó el envío: ' . $result['error']]);
    }
}
