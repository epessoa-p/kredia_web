<?php

namespace App\Http\Controllers\Loans;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanContract;
use App\Models\LoanContractAttachment;
use App\Support\HtmlSanitizer;
use App\Support\Printing\DocumentRenderer;
use App\Support\Printing\PrintSettings;
use App\Support\Printing\PrintVariables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Contrato de UN préstamo: se imprime con la plantilla única de la empresa (PrintController).
 * Aquí se guarda lo propio del préstamo: texto personalizado (opcional), firmas y adjuntos.
 */
class LoanContractController extends Controller
{
    public function __construct()
    {
        $this->middleware('check-permission:loans.view');
    }

    public function edit(Loan $loan)
    {
        $this->authorizeCompany($loan);
        $loan->load('client', 'product', 'contract.attachments', 'company');
        $template = PrintSettings::for($loan->company, 'loan_contract');

        return view('loans.contracts.edit', [
            'loan' => $loan,
            'contract' => $loan->contract,
            'body' => trim((string) $loan->contract?->body) !== '' ? $loan->contract->body : $template['body'],
            'customized' => trim((string) $loan->contract?->body) !== '',
            'defaultSize' => $template['settings']['default_size'],
            'groups' => PrintVariables::groups('loan_contract'),
            'blocks' => PrintVariables::BLOCKS['loan_contract'],
            'conditions' => PrintVariables::CONDITIONS['loan_contract'],
        ]);
    }

    public function update(Request $request, Loan $loan)
    {
        $this->authorizeCompany($loan);

        try {
            $validated = $request->validate([
                'body' => 'nullable|string|max:60000',
                'use_template' => 'nullable|boolean',
                'lender_signature_data' => 'nullable|string',
                'client_signature_data' => 'nullable|string',
                'attachments.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            ]);

            $contract = LoanContract::firstOrCreate(
                ['loan_id' => $loan->id],
                ['company_id' => $loan->company_id, 'status' => 'draft'],
            );

            $payload = [];
            if ($request->has('body') || $request->boolean('use_template')) {
                $template = (string) PrintSettings::for($loan->company, 'loan_contract')['body'];
                $body = HtmlSanitizer::clean((string) ($validated['body'] ?? ''));
                // Si es igual a la plantilla o se pidió volver a ella, el préstamo usa la plantilla de la empresa.
                $payload['body'] = $request->boolean('use_template') || $this->same($body, $template) ? null : $body;
            }

            foreach (['lender' => 'lender_signature_data', 'client' => 'client_signature_data'] as $who => $field) {
                $path = $this->storeSignature($validated[$field] ?? null, $who, $loan);
                if ($path) {
                    $payload["{$who}_signature_path"] = $path;
                    $payload["{$who}_signed_at"] = now();
                    if ($who === 'lender') {
                        $payload['lender_signed_by'] = auth()->id();
                    }
                }
            }

            $lenderSigned = !empty($payload['lender_signature_path']) || $contract->lender_signature_path;
            $clientSigned = !empty($payload['client_signature_path']) || $contract->client_signature_path;
            $payload['status'] = $lenderSigned && $clientSigned ? 'signed' : 'draft';
            if ($payload['status'] === 'signed' && !$contract->signed_at) {
                $payload['signed_at'] = now();
                $payload['signed_by'] = auth()->id();
            }

            $contract->update($payload);

            foreach ((array) $request->file('attachments', []) as $file) {
                if (!$file) {
                    continue;
                }
                LoanContractAttachment::create([
                    'loan_contract_id' => $contract->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $file->store('loan-contracts/attachments', 'public'),
                    'mime_type' => $file->getClientMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
            }

            return redirect()->route('loans.contract.edit', $loan)->with('success', 'Contrato guardado.');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Error al guardar contrato de préstamo', ['loan_id' => $loan->id, 'message' => $exception->getMessage()]);

            return back()->withInput()->withErrors(['error' => 'No fue posible guardar el contrato.']);
        }
    }

    /** Versión anterior guardada (contratos hechos antes de las plantillas únicas). */
    public function previous(Loan $loan)
    {
        $this->authorizeCompany($loan);
        $content = HtmlSanitizer::clean((string) $loan->contract?->content);
        abort_if(trim(strip_tags($content)) === '', 404, 'Este préstamo no tiene una versión anterior guardada.');

        return view('loans.contracts.pdf', compact('content'));
    }

    /** Contrato en Word (mismo contenido que la impresión). */
    public function downloadWord(Loan $loan)
    {
        $this->authorizeCompany($loan);
        $loan->loadMissing('contract', 'company');
        $doc = DocumentRenderer::contract('loan_contract', $loan, $loan->company, 'letter',
            bodyOverride: trim((string) $loan->contract?->body) !== '' ? $loan->contract->body : null);

        return response(view('printing.contract', $doc + ['pdf' => true])->render(), 200, [
            'Content-Type' => 'application/msword; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="contrato-PR-' . str_pad((string) $loan->numero, 5, '0', STR_PAD_LEFT) . '.doc"',
        ]);
    }

    private function storeSignature(?string $data, string $who, Loan $loan): ?string
    {
        if (!$data || !str_starts_with($data, 'data:image/png;base64,')) {
            return null;
        }
        $binary = base64_decode(str_replace(' ', '+', substr($data, strlen('data:image/png;base64,'))), true);
        if ($binary === false || strlen($binary) > 2_000_000 || !str_starts_with($binary, "\x89PNG")) {
            return null;
        }
        $path = "loan-contracts/signatures/{$who}-{$loan->id}-" . now()->format('YmdHis') . '.png';
        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    private function same(string $a, string $b): bool
    {
        // Se compara el texto (el editor puede reordenar etiquetas sin que el usuario cambie nada).
        $norm = fn ($s) => preg_replace('/\s+/u', ' ', trim(html_entity_decode(strip_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $norm($a) === $norm($b);
    }

    protected function authorizeCompany(Loan $loan): void
    {
        if (!auth()->user()->is_super_admin && $loan->company_id !== auth()->user()->getCurrentCompany()?->id) {
            abort(403);
        }
    }
}
