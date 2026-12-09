<?php

namespace App\Models\Concerns;

use App\Support\Sedes;

/** Al crearse, el registro queda con la sede de la sesión del personal que lo hizo (ver Sedes). */
trait RegistraSede
{
    public static function bootRegistraSede(): void
    {
        static::creating(function ($modelo) {
            if (blank($modelo->getAttribute('sede'))) {
                $modelo->setAttribute('sede', Sedes::actual());
            }
        });
    }
}
