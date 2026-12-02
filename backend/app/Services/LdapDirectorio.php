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
 *
 * Sin cuenta de servicio hay un «modo directo» (ver modoDirecto()): el DN de la persona se
 * arma con la plantilla LDAP_USER_DN, se entra con su propia clave y con esa misma
 * conexión se lee su entrada (en el directorio de la UMAG cada persona puede leer la suya).
 */
class LdapDirectorio
{
    /** Código LDAP de «credenciales inválidas» (clave mala, cuenta bloqueada o vencida en AD). */
    public const CREDENCIALES_INVALIDAS = 49;

    public function configurado(): bool
    {
        return ! empty($this->config()['hosts']);
    }

    /** Sin cuenta de servicio y con una plantilla de DN que tiene {usuario}. */
    public function modoDirecto(): bool
    {
        $plantilla = $this->plantillaDn();

        return trim((string) ($this->config()['username'] ?? '')) === ''
            && $plantilla !== null
            && str_contains($plantilla, '{usuario}');
    }

    /** LDAP_USER_DN, p. ej. «uid={usuario},ou=personas,dc=umag,dc=cl»; null si está vacía. */
    public function plantillaDn(): ?string
    {
        $plantilla = trim((string) config('ldap.user_dn'));

        return $plantilla !== '' ? $plantilla : null;
    }

    /**
     * El DN de la persona según la plantilla; null si el nombre trae caracteres que no
     * corresponden a un usuario. Se rechaza en vez de escapar: con una coma, un «=» o una
     * barra se podría alterar el DN y entrar como otra entrada del directorio.
     */
    public function dnDeUsuario(string $usuario): ?string
    {
        $plantilla = $this->plantillaDn();

        if ($plantilla === null || ! preg_match('/^[\pL\pN._@-]{1,128}$/u', $usuario)) {
            return null;
        }

        return str_replace('{usuario}', $usuario, $plantilla);
    }

    /**
     * Modo directo: entra como la persona (el bind con su clave es la verificación) y lee
     * su entrada con esa misma conexión. Null si el nombre no es válido o la clave está
     * vacía: un bind con clave vacía es anónimo y el servidor lo aceptaría sin verificar
     * nada. Si la búsqueda no la encuentra, devuelve solo su DN (el login dirá que no
     * tiene correo).
     *
     * @return array<string, mixed>|null
     *
     * @throws LdapRecordException
     */
    public function entrarComoPersona(Connection $conexion, string $usuario, string $password): ?array
    {
        $dn = $this->dnDeUsuario($usuario);

        if ($dn === null || $password === '') {
            return null;
        }

        $conexion->connect($dn, $password);

        return $this->buscar($conexion, $usuario) ?? ['dn' => $dn];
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
     * está. Con varios atributos configurados (LDAP_USER_ATTRIBUTE=uid,employeeNumber) la
     * persona puede escribir cualquiera de ellos. Si lo que escribió parece un RUT, también
     * se busca escrito como «12345678-9» (sin puntos), que es como lo guarda el directorio.
     * LdapRecord escapa el valor, así que un «*» no sirve de comodín.
     *
     * @return array<string, mixed>|null
     */
    public function buscar(Connection $conexion, string $usuario): ?array
    {
        $condiciones = [];
        foreach ($this->atributosUsuario() as $atributo) {
            foreach (array_unique(array_filter([$usuario, self::rut($usuario)])) as $valor) {
                $condiciones[] = [$atributo, $valor];
            }
        }

        $query = $conexion->query();

        if (count($condiciones) === 1) {
            return $query->where($condiciones[0][0], '=', $condiciones[0][1])->first();
        }

        return $query->orFilter(function ($q) use ($condiciones) {
            foreach ($condiciones as [$atributo, $valor]) {
                $q->where($atributo, '=', $valor);
            }
        })->first();
    }

    /**
     * «8.345.323-6», «8345323-6», «83453236» o «8345323-k» → «8345323-6» / «8345323-K»;
     * null si no tiene forma de RUT (un uid como «emunoz» no la tiene).
     */
    public static function rut(string $texto): ?string
    {
        $limpio = strtoupper(str_replace(['.', ' '], '', trim($texto)));

        if (! preg_match('/^(\d{6,8})-?([\dK])$/', $limpio, $m)) {
            return null;
        }

        return "{$m[1]}-{$m[2]}";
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

    /** Los atributos por los que se busca a la persona, en minúscula (ver buscar()). */
    public function atributosUsuario(): array
    {
        $nombres = array_filter(array_map('trim', explode(',', (string) config('ldap.attributes.user'))));

        return $nombres ? array_values(array_unique(array_map('strtolower', $nombres))) : ['mail'];
    }

    /** Para mostrarlos: «uid o employeenumber». */
    public function atributoUsuario(): string
    {
        return implode(' o ', $this->atributosUsuario());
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
