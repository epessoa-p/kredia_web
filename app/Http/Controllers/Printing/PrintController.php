<?php

namespace App\Http\Controllers\Printing;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Loan;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use App\Support\Printing\DocumentData;
use App\Support\Printing\DocumentRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * Impresión de los 4 documentos únicos (web y API): contrato de préstamo, de compra,
 * de venta a crédito y el recibo. ?size=ticket|half|letter · ?format=pdf · ?print=1 (imprime al abrir).
 */
class PrintController extends Controller
{
    public function loanContract(Request $request, Loan $loan)
    {
        $company = $this->company($request, $loan->company_id, 'loans.view');
        $loan->loadMissing('contract');
        $doc = DocumentRenderer::contract('loan_contract', $loan, $company, $request->query('size'),
            bodyOverride: trim((string) $loan->contract?->body) !== '' ? $loan->contract->body : null);

        return $this->output($request, 'printing.contract', $doc, 'contrato-PR-' . $loan->numero);
    }

    public function purchaseContract(Request $request, Purchase $purchase)
    {
        $company = $this->company($request, $purchase->company_id, 'purchases.view');
        $doc = DocumentRenderer::contract('purchase_contract', $purchase, $company, $request->query('size'));

        return $this->output($request, 'printing.contract', $doc, 'compra-CO-' . $purchase->numero);
    }

    public function saleContract(Request $request, Sale $sale)
    {
        $company = $this->company($request, $sale->company_id, 'sales.view');
        abort_unless($sale->isCredit(), 404, 'Solo las ventas a crédito tienen contrato.');
        $doc = DocumentRenderer::contract('sale_contract', $sale, $company, $request->query('size'));

        return $this->output($request, 'printing.contract', $doc, 'venta-VE-' . $sale->numero);
    }

    public function receipt(Request $request, string $type, int $id)
    {
        abort_unless(in_array($type, DocumentData::RECEIPT_TYPES, true), 404);
        $permission = match ($type) {
            'loan-payment' => ['payments.view', 'loans.view'],
            'purchase' => ['purchases.view'],
            default => ['sales.view'],
        };
        $company = $this->company($request, null, ...$permission);
        $doc = DocumentRenderer::receipt($type, $id, $company, $request->query('size'));

        return $this->output($request, 'printing.receipt', $doc, 'recibo-' . $type . '-' . $id);
    }

    /** HTML para imprimir desde el navegador, o PDF (?format=pdf) para descargar o compartir. */
    private function output(Request $request, string $view, array $doc, string $filename)
    {
        if ($request->query('format') !== 'pdf' && !$request->is('api/*')) {
            return response()->view($view, $doc);
        }

        return self::pdf($view, $doc, $filename);
    }

    /** PDF del documento en su tamaño (lo usan también los endpoints antiguos de la app). */
    public static function pdf(string $view, array $doc, string $filename)
    {
        $html = view($view, $doc + ['pdf' => true])->render();
        $paper = match ($doc['size']) {
            'ticket' => [0, 0, 226.77, 841.89],   // 80 mm × 297 mm
            'half' => [0, 0, 612, 396],           // media carta horizontal
            default => 'letter',
        };

        return Pdf::loadHTML($html)->setPaper($paper)->setOption('isFontSubsettingEnabled', true)
            ->download($filename . '.pdf');
    }

    /**
     * Empresa activa (web: sesión; API: token) y permiso (cualquiera de la lista).
     * Si $ownerCompanyId no coincide con la empresa activa → 404 (no se revela que existe).
     */
    private function company(Request $request, ?int $ownerCompanyId, string ...$permissions): Company
    {
        /** @var User $user */
        $user = $request->user();
        $company = $request->attributes->get('apiCompany') ?? $user?->getCurrentCompany();
        abort_unless($company, 403, 'Selecciona una empresa.');
        abort_if($ownerCompanyId !== null && (int) $ownerCompanyId !== (int) $company->id, 404);

        $allowed = collect($permissions)->contains(fn ($p) => $user->hasPermissionInCompany($p, $company));
        abort_unless($allowed, 403, 'No tienes permiso para imprimir este documento.');

        return $company;
    }
}
