<?php

namespace App\Support;

use App\Models\Staff;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Los lugares donde trabaja el personal. Cada sesión del personal elige en cuál está
 * (se guarda en su token, así dos computadores de la misma cuenta pueden estar en sedes
 * distintas) y lo que registra desde ahí queda con esa sede: entradas, préstamos,
 * reservas y la bitácora. Lo anterior a esto, y lo que hacen los usuarios desde el
 * portal, queda sin sede.
 */
final class Sedes
{
    /** Valor del filtro para lo registrado sin sede (lo anterior a las sedes, el portal). */
    public const SIN_SEDE = 'sin_sede';

    public const TODAS = [
        'campus_central' => 'Biblioteca Campus Central',
        'hcm' => 'Biblioteca HCM',
        'instituto_patagonia' => 'Biblioteca Instituto de la Patagonia',
        'puerto_natales' => 'Biblioteca Puerto Natales',
        'puerto_williams' => 'Campus Puerto Williams',
        'cadi' => 'CADI',
    ];

    /** La sede de la sesión del personal que hace la petición, o null (portal, comandos, sin elegir). */
    public static function actual(): ?string
    {
        $usuario = request()->user();
        if (! $usuario instanceof Staff) {
            return null;
        }

        $token = $usuario->currentAccessToken();
        $sede = $token instanceof PersonalAccessToken ? $token->getAttribute('sede') : null;

        return self::valida($sede) ? $sede : null;
    }

    public static function valida(mixed $sede): bool
    {
        return is_string($sede) && array_key_exists($sede, self::TODAS);
    }

    /**
     * Aplica el filtro de sede de un reporte: una sede válida filtra por ella, SIN_SEDE deja
     * solo lo que no tiene sede, y cualquier otro valor (vacío = «Todas») no filtra.
     */
    public static function filtrar($query, string $columna, mixed $sede): void
    {
        if (self::valida($sede)) {
            $query->where($columna, $sede);
        } elseif ($sede === self::SIN_SEDE) {
            $query->whereNull($columna);
        }
    }

    public static function nombre(?string $sede): ?string
    {
        return $sede === null ? null : (self::TODAS[$sede] ?? null);
    }

    /** Para los filtros: [{clave, nombre}] en el orden de arriba. */
    public static function opciones(): array
    {
        return collect(self::TODAS)->map(fn ($nombre, $clave) => ['clave' => $clave, 'nombre' => $nombre])->values()->all();
    }
}
