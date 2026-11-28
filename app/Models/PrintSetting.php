<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Configuración de una empresa para un documento impreso (contratos y recibos). Ver config/printing.php. */
class PrintSetting extends Model
{
    use Concerns\BelongsToCompany;

    protected $fillable = ['company_id', 'document', 'settings', 'body', 'updated_by'];

    protected $casts = ['settings' => 'array'];
}
