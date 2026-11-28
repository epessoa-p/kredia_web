<?php

namespace App\Services\Finance;

/** Error de negocio de Finanzas; el mensaje se muestra tal cual (web: flash/validación, API: 422). */
class FinanceException extends \RuntimeException
{
    /** @param string|null $field campo del formulario al que corresponde el error */
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }

    /** Formato estándar de la API y de la web: errors{campo: [mensaje]}. */
    public function errors(): array
    {
        return [$this->field ?? 'general' => [$this->getMessage()]];
    }
}
