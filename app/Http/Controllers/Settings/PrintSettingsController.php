<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\PrintSetting;
use App\Models\Purchase;
use App\Models\Sale;
use App\Support\HtmlSanitizer;
use App\Support\Printing\DocumentRenderer;
use App\Support\Printing\PrintSettings;
use App\Support\Printing\PrintVariables;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Plantillas de impresión": cada empresa configura los textos (cláusulas) y opciones de sus
 * 4 documentos únicos. El diseño está en el código; aquí solo se guarda la configuración.
 */
class PrintSettingsController extends Controller
{
    public function edit(Request $request)
    {
        $company = $this->company();
        $documents = PrintSettings::available($company);
        $active = in_array($request->query('doc'), $documents, true) ? $request->query('doc') : ($documents[0] ?? 'receipt');

        $configs = [];
        foreach ($documents as $doc) {
            $configs[$doc] = PrintSettings::for($company, $doc) + [
                'label' => config("printing.documents.$doc.label"),
                'groups' => PrintVariables::groups($doc),
                'blocks' => PrintVariables::BLOCKS[$doc],
                'conditions' => PrintVariables::CONDITIONS[$doc],
                'sample' => $this->sampleUrl($company, $doc),
            ];
        }

        return view('settings.printing', compact('company', 'documents', 'active', 'configs'));
    }

    public function update(Request $request, string $document)
    {
        $company = $this->company();
        abort_unless(in_array($document, PrintSettings::available($company), true), 404);

        [$settings, $body] = $this->validated($request, $document);

        PrintSetting::updateOrCreate(
            ['company_id' => $company->id, 'document' => $document],
            ['settings' => $settings, 'body' => $body, 'updated_by' => auth()->id()],
        );

        return redirect()->route('print-settings.edit', ['doc' => $document])
            ->with('success', config("printing.documents.$document.label") . ': cambios guardados.');
    }

    /** Vuelve a los textos y opciones originales del sistema. */
    public function reset(string $document)
    {
        $company = $this->company();
        abort_unless(in_array($document, PrintSettings::DOCUMENTS, true), 404);
        PrintSetting::where('document', $document)->delete();

        return redirect()->route('print-settings.edit', ['doc' => $document])
            ->with('success', config("printing.documents.$document.label") . ': se restauró el texto original.');
    }

    /** Vista previa con lo que está en el formulario (sin guardar), usando un documento real de la empresa. */
    public function preview(Request $request, string $document)
    {
        $company = $this->company();
        abort_unless(in_array($document, PrintSettings::available($company), true), 404);
        [$settings, $body] = $this->validated($request, $document);
        $size = $request->input('size');

        if ($document === 'receipt') {
            [$type, $id] = $this->sampleReceipt($company) ?? abort(404, 'Aún no hay pagos ni ventas para mostrar un recibo de ejemplo.');
            $doc = DocumentRenderer::receipt($type, $id, $company, $size);
            $doc['settings'] = array_replace($doc['settings'], $settings);

            return response()->view('printing.receipt', $doc + ['pdf' => true]);
        }

        $model = $this->sampleModel($company, $document) ?? abort(404, 'Aún no hay registros para mostrar una vista previa.');
        $doc = DocumentRenderer::contract($document, $model, $company, $size, $settings, $body ?? PrintSettings::defaultBody($document));

        return response()->view('printing.contract', $doc + ['pdf' => true]);
    }

    /** @return array{0: array, 1: ?string} [settings, body] */
    private function validated(Request $request, string $document): array
    {
        $sizes = array_keys(config('printing.sizes'));

        if ($document === 'receipt') {
            $v = $request->validate([
                'default_size' => ['required', Rule::in($sizes)],
                'footer' => ['nullable', 'string', 'max:300'],
                'header_note' => ['nullable', 'string', 'max:200'],
            ]);

            return [[
                'default_size' => $v['default_size'],
                'footer' => trim((string) ($v['footer'] ?? '')),
                'header_note' => trim((string) ($v['header_note'] ?? '')),
                'show_logo' => $request->boolean('show_logo'),
                'show_signature' => $request->boolean('show_signature'),
                'show_balance' => $request->boolean('show_balance'),
            ], null];
        }

        $v = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'currency_words' => ['required', 'string', 'max:40'],
            'term_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'default_size' => ['required', Rule::in($sizes)],
            'notes' => ['nullable', 'array', 'max:3'],
            'notes.*' => ['nullable', 'string', 'max:300'],
            'signature_client' => ['nullable', 'string', 'max:120'],
            'signature_company' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:60000'],
        ], [
            'title.required' => 'Escribe el título del documento.',
            'body.required' => 'El texto del contrato no puede quedar vacío.',
            'accent_color.regex' => 'Elige un color válido.',
        ]);

        return [[
            'title' => trim($v['title']),
            'city' => trim((string) ($v['city'] ?? '')),
            'currency_words' => mb_strtoupper(trim($v['currency_words'])),
            'term_days' => (int) ($v['term_days'] ?? 0),
            'accent_color' => $v['accent_color'],
            'default_size' => $v['default_size'],
            'notes' => array_values(array_filter(array_map('trim', $v['notes'] ?? []), fn ($n) => $n !== '')),
            'signature_client' => trim((string) ($v['signature_client'] ?? '')),
            'signature_company' => trim((string) ($v['signature_company'] ?? '')),
            'show_logo' => $request->boolean('show_logo'),
            'show_number' => $request->boolean('show_number'),
        ], HtmlSanitizer::clean($v['body'])];
    }

    private function sampleModel(Company $company, string $document): Loan|Purchase|Sale|null
    {
        return match ($document) {
            'loan_contract' => Loan::where('company_id', $company->id)->latest('id')->first(),
            'purchase_contract' => Purchase::where('company_id', $company->id)->latest('id')->first(),
            'sale_contract' => Sale::where('company_id', $company->id)->where('payment_type', Sale::PAYMENT_CREDIT)->latest('id')->first(),
            default => null,
        };
    }

    private function sampleReceipt(Company $company): ?array
    {
        $payment = LoanPayment::whereHas('loan', fn ($q) => $q->where('company_id', $company->id))->latest('id')->value('id');
        if ($payment) {
            return ['loan-payment', $payment];
        }
        $sale = Sale::where('company_id', $company->id)->latest('id')->value('id');

        return $sale ? ['sale', $sale] : null;
    }

    private function sampleUrl(Company $company, string $document): bool
    {
        return $document === 'receipt' ? (bool) $this->sampleReceipt($company) : (bool) $this->sampleModel($company, $document);
    }

    private function company(): Company
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 403, 'Selecciona una empresa.');

        return $company;
    }
}
