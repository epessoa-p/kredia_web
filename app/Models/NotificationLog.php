<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Registro de cada recordatorio enviado (WhatsApp). Evita repetir el mismo aviso el mismo día. */
class NotificationLog extends Model
{
    use Concerns\BelongsToCompany;

    public const TYPES = [
        'due_tomorrow' => 'Vence mañana',
        'due_today' => 'Vence hoy',
        'overdue' => 'Atrasado',
        'test' => 'Prueba',
    ];

    protected $fillable = [
        'company_id', 'client_id', 'loan_id', 'channel', 'type', 'reference', 'phone', 'message',
        'status', 'provider_id', 'error', 'sent_on',
    ];

    protected $casts = ['sent_on' => 'date'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class)->withTrashed();
    }
}
