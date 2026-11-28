<?php

namespace Tests\Feature\Notifications;

use App\Models\Client;
use App\Models\Company;
use App\Models\Loan;
use App\Models\NotificationLog;
use App\Services\Notifications\PaymentReminderService;
use App\Services\Notifications\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WhatsAppReminderTest extends TestCase
{
    use RefreshDatabase, BuildsTenants;

    private function companyWithInstallmentDueTomorrow(): array
    {
        $company = $this->company($this->plan(['pawn', 'installments', 'notifications', 'mobile_app']));
        $company->whatsapp_settings = ['enabled' => true, 'phone_number_id' => '999', 'access_token' => 'secreto-123'];
        $company->save();

        $client = Client::create(['company_id' => $company->id, 'name' => 'Ana Pérez', 'phone' => '77317663']);
        $branch = \App\Models\Branch::create([
            'company_id' => $company->id, 'name' => 'Matriz',
            'warehouse_id' => \App\Models\Warehouse::create(['company_id' => $company->id, 'name' => 'A', 'code' => 'A-' . $company->id])->id,
        ]);
        $loan = Loan::create([
            'company_id' => $company->id, 'branch_id' => $branch->id, 'client_id' => $client->id, 'created_by' => $this->superAdmin()->id,
            'loan_kind' => 'installment', 'amount' => 300, 'interest_rate' => 10, 'term_months' => 1,
            'status' => Loan::STATUS_ACTIVE, 'installments_count' => 1, 'installment_amount' => 330,
        ]);
        $loan->installments()->create(['number' => 1, 'due_date' => today()->addDay(), 'capital' => 300, 'interest' => 30, 'amount' => 330]);

        return [$company->fresh(), $loan];
    }

    public function test_sends_due_tomorrow_reminder_once_per_day(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
        [$company] = $this->companyWithInstallmentDueTomorrow();
        $service = app(PaymentReminderService::class);

        $this->assertSame([1, 0], $service->send($company));
        $this->assertSame([0, 0], $service->send($company)); // mismo día: no se repite

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['to'] === '59177317663'
            && $request['template']['name'] === 'recordatorio_pago'
            && $request['template']['components'][0]['parameters'][0]['text'] === 'Ana Pérez');
        $this->assertSame('sent', NotificationLog::withoutGlobalScopes()->first()->status);
    }

    public function test_failed_send_is_logged_and_retried_next_run(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template not approved']], 400)]);
        [$company] = $this->companyWithInstallmentDueTomorrow();

        $this->assertSame([0, 1], app(PaymentReminderService::class)->send($company));
        $log = NotificationLog::withoutGlobalScopes()->first();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('Template not approved', $log->error);
        // Un envío fallido no cuenta como enviado: sigue pendiente.
        $this->assertSame(1, app(PaymentReminderService::class)->pending($company)->count());
    }

    public function test_phone_normalization_and_chat_link(): void
    {
        $wa = app(WhatsAppService::class);

        $this->assertSame('59177317663', $wa->normalizePhone('773-17663'));
        $this->assertSame('59177317663', $wa->normalizePhone('+591 77317663'));
        $this->assertNull($wa->normalizePhone('123'));
        $this->assertStringStartsWith('https://wa.me/59177317663?text=Hola', $wa->chatLink('77317663', 'Hola Ana'));
    }

    public function test_token_is_encrypted_and_never_exposed_in_json(): void
    {
        [$company] = $this->companyWithInstallmentDueTomorrow();

        $raw = \DB::table('companies')->where('id', $company->id)->value('whatsapp_settings');
        $this->assertStringNotContainsString('secreto-123', $raw);
        $this->assertArrayNotHasKey('whatsapp_settings', $company->toArray());
        $this->assertSame('secreto-123', Company::find($company->id)->whatsapp_settings['access_token']);
    }
}
