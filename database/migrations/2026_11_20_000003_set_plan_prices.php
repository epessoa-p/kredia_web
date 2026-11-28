<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Precios sugeridos (Bs/mes) de los planes iniciales. Solo se aplican si el plan sigue en 0
 * (no pisa un precio que el superadmin ya haya cambiado).
 */
return new class extends Migration
{
    public const PRICES = ['basico' => 199, 'pro' => 399, 'empresa' => 799];

    public function up(): void
    {
        foreach (self::PRICES as $slug => $price) {
            DB::table('plans')->where('slug', $slug)->where('price', 0)->update(['price' => $price, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
    }
};
