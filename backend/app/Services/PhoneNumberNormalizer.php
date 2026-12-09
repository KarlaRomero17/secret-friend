<?php

namespace App\Services;

class PhoneNumberNormalizer
{
    /**
     * Normaliza un teléfono a formato internacional básico:
     * quita espacios/guiones/paréntesis y convierte el prefijo 00 en +.
     *
     * La validación E.164 (regex) se aplica en los Form Requests; aquí
     * no se asume ningún país por defecto.
     */
    public function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $cleaned = preg_replace('/[\s\-().]/u', '', trim($phone)) ?? '';

        if (str_starts_with($cleaned, '00')) {
            $cleaned = '+'.substr($cleaned, 2);
        }

        return $cleaned;
    }
}
