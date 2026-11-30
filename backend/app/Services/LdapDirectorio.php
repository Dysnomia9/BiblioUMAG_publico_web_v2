<?php

namespace App\Services;

use LdapRecord\Connection;
use LdapRecord\LdapInterface;
use LdapRecord\LdapRecordException;

/**
 * El directorio institucional (LDAP/Active Directory de la UMAG), compartido por el login
 * (LdapAuthController) y el diagnóstico `php artisan ldap:probar`. Patrón «search + bind»:
 * entra con la cuenta de servicio, busca a la persona por el atributo configurado y recién
 * ahí prueba su contraseña, sin suponer un formato de DN.
 */
class LdapDirectorio
{
    /** Código LDAP de «credenciales inválidas» (clave mala, cuenta bloqueada o vencida en AD). */
    public const CREDENCIALES_INVALIDAS = 49;

    public function configurado(): bool
    {
        return ! empty($this->config()['hosts']);
    }

    /** Conexión nueva, todavía sin autenticar. */
    public function conexion(): Connection
    {
        $config = $this->config();

        return new Connection([
            'hosts' => $config['hosts'],
            'port' => $config['port'],
            'base_dn' => $config['base_dn'],
            'timeout' => $config['timeout'],
            'use_tls' => $config['use_tls'],
            'use_starttls' => $config['use_starttls'],
            'use_sasl' => $config['use_sasl'],
            'sasl_options' => $config['sasl_options'],
            // Las pruebas cambian el driver por LdapRecord\Testing\LdapFake.
        ], app(LdapInterface::class));
    }

    /** Entra con la cuenta de servicio (LDAP_BIND_USERNAME/PASSWORD). */
    public function entrarComoServicio(Connection $conexion): void
    {
        $config = $this->config();
        $conexion->connect($config['username'], $config['password']);
    }

    /**
     * La entrada de la persona, buscada con la cuenta de servicio ya conectada; null si no
     * está. LdapRecord escapa el valor, así que un «*» no sirve de comodín.
     *
     * @return array<string, mixed>|null
     */
    public function buscar(Connection $conexion, string $usuario): ?array
    {
        return $conexion->query()->where($this->atributoUsuario(), '=', $usuario)->first();
    }

    /**
     * Prueba la contraseña de la persona: el bind exitoso es la verificación, LDAP no
     * entrega contraseñas para comparar.
     *
     * @throws LdapRecordException
     */
    public function verificarClave(Connection $conexion, array $entrada, string $password): void
    {
        $conexion->connect($this->dn($entrada), $password);
    }

    /** @param array<string, mixed> $entrada */
    public function dn(array $entrada): string
    {
        $dn = $entrada['dn'] ?? '';

        return is_array($dn) ? (string) ($dn[0] ?? '') : (string) $dn;
    }

    /** @param array<string, mixed> $entrada */
    public function correo(array $entrada): ?string
    {
        $valor = $entrada[$this->atributoCorreo()] ?? null;
        $valor = is_array($valor) ? ($valor[0] ?? null) : $valor;
        $valor = is_string($valor) ? trim($valor) : '';

        return $valor !== '' ? $valor : null;
    }

    /** ¿La clave de la persona fue rechazada, o falló otra cosa (servidor, red, cifrado)? */
    public static function esClaveInvalida(LdapRecordException $e): bool
    {
        return $e->getDetailedError()?->getErrorCode() === self::CREDENCIALES_INVALIDAS;
    }

    /** Código, mensaje y diagnóstico del servidor, para el log y `ldap:probar` (sin contraseñas). */
    public static function detalle(LdapRecordException $e): string
    {
        $error = $e->getDetailedError();

        if (! $error) {
            return $e->getMessage();
        }

        return trim(sprintf('[%d] %s %s', $error->getErrorCode(), $error->getErrorMessage(), $error->getDiagnosticMessage() ?? ''));
    }

    public function atributoUsuario(): string
    {
        return $this->atributo('user');
    }

    public function atributoCorreo(): string
    {
        return $this->atributo('email');
    }

    /**
     * El nombre del atributo en minúscula: así llegan las claves de una entrada
     * (ldap_get_entries), aunque se configure «userPrincipalName». Vacío vale «mail».
     */
    private function atributo(string $cual): string
    {
        $nombre = trim((string) config("ldap.attributes.{$cual}"));

        return strtolower($nombre !== '' ? $nombre : 'mail');
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        return config('ldap.connections.'.config('ldap.default'));
    }
}
