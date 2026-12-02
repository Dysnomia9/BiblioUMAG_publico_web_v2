<?php

namespace App\Console\Commands;

use App\Services\LdapDirectorio;
use App\Services\LoginUnificadoService;
use Illuminate\Console\Command;
use LdapRecord\LdapRecordException;

/**
 * Para el día en que Informática entrega los datos del directorio: comprueba paso a paso
 * la configuración LDAP (conexión con la cuenta de servicio, búsqueda de una persona, su
 * correo, la cuenta de BiblioUMAG que le corresponde y, si se pide, su contraseña) y dice
 * en qué paso falla. Sin cuenta de servicio (modo directo, LDAP_USER_DN) solo se puede
 * probar entrando como una persona con --clave. No muestra ni guarda contraseñas.
 */
class ProbarLdap extends Command
{
    protected $signature = 'ldap:probar
        {usuario? : Lo que la persona escribiría en el login (su correo, RUT o nombre de usuario, según LDAP_USER_ATTRIBUTE)}
        {--clave : Pide además su contraseña (sin mostrarla) y prueba entrar como esa persona}';

    protected $description = 'Prueba la configuración del login institucional (LDAP) paso a paso';

    public function handle(LdapDirectorio $directorio, LoginUnificadoService $login): int
    {
        if (! $directorio->configurado()) {
            $this->error('LDAP_HOST está vacío: el login institucional está apagado.');

            return self::FAILURE;
        }

        $config = config('ldap.connections.'.config('ldap.default'));
        $cifrado = $config['use_tls'] ? 'LDAPS' : ($config['use_starttls'] ? 'STARTTLS' : 'sin cifrar');
        $this->line(sprintf('Servidor: %s, puerto %d, %s. Base: «%s».', implode(', ', $config['hosts']), $config['port'], $cifrado, $config['base_dn']));
        $this->line("Busca por «{$directorio->atributoUsuario()}» y toma el correo de «{$directorio->atributoCorreo()}».");

        if ($directorio->modoDirecto()) {
            return $this->probarDirecto($directorio, $login);
        }

        $conexion = $directorio->conexion();

        try {
            $directorio->entrarComoServicio($conexion);
        } catch (LdapRecordException $e) {
            $this->error('✗ No se pudo entrar con la cuenta de servicio: '.LdapDirectorio::detalle($e));
            $this->line(LdapDirectorio::esClaveInvalida($e)
                ? '  El servidor responde: revisa LDAP_BIND_USERNAME y LDAP_BIND_PASSWORD.'
                : '  Revisa LDAP_HOST, LDAP_PORT, el cifrado (LDAP_TLS / LDAP_STARTTLS) y que el servidor sea alcanzable desde aquí.');

            return self::FAILURE;
        }

        $this->info('✓ Conectado con la cuenta de servicio.');

        if (! $usuario = trim((string) $this->argument('usuario'))) {
            $this->line('Para probar con una persona: php artisan ldap:probar <usuario> [--clave]');

            return self::SUCCESS;
        }

        try {
            $entrada = $directorio->buscar($conexion, $usuario);
        } catch (LdapRecordException $e) {
            $this->error('✗ Falló la búsqueda: '.LdapDirectorio::detalle($e).'. Revisa LDAP_BASE_DN.');

            return self::FAILURE;
        }

        if (! $entrada) {
            $this->error("✗ Nadie tiene «{$directorio->atributoUsuario()}» = «{$usuario}» bajo «{$config['base_dn']}». Revisa LDAP_USER_ATTRIBUTE y LDAP_BASE_DN.");

            return self::FAILURE;
        }

        $this->info('✓ Encontrado: '.$directorio->dn($entrada));

        if (($cuentas = $this->revisarCorreo($directorio, $login, $entrada)) === null) {
            return self::FAILURE;
        }

        if (! $this->option('clave')) {
            return $cuentas ? self::SUCCESS : self::FAILURE;
        }

        try {
            $directorio->verificarClave($conexion, $entrada, (string) $this->secret('Contraseña de esa persona'));
        } catch (LdapRecordException $e) {
            $this->error(LdapDirectorio::esClaveInvalida($e)
                ? '✗ El directorio rechazó la contraseña (o la cuenta está bloqueada o vencida).'
                : '✗ Falló la verificación de la contraseña: '.LdapDirectorio::detalle($e));

            return self::FAILURE;
        }

        $this->info('✓ Contraseña aceptada.');

        return $cuentas ? self::SUCCESS : self::FAILURE;
    }

    /** Sin cuenta de servicio: entra como la persona con su DN armado desde LDAP_USER_DN. */
    private function probarDirecto(LdapDirectorio $directorio, LoginUnificadoService $login): int
    {
        $this->line("Modo directo (sin cuenta de servicio). Plantilla del DN: «{$directorio->plantillaDn()}».");

        if (! $usuario = trim((string) $this->argument('usuario'))) {
            $this->line('Sin cuenta de servicio solo se puede probar entrando como una persona: php artisan ldap:probar <usuario> --clave');

            return self::SUCCESS;
        }

        if (! $dn = $directorio->dnDeUsuario($usuario)) {
            $this->error("✗ «{$usuario}» no es un nombre de usuario válido (solo letras, números, «.», «_», «@» y «-»).");

            return self::FAILURE;
        }

        $this->line("DN: {$dn}");

        if (! $this->option('clave')) {
            $this->line('Sin cuenta de servicio no se puede leer el directorio sin la contraseña de la persona: agrega --clave.');

            return self::SUCCESS;
        }

        try {
            $entrada = $directorio->entrarComoPersona($directorio->conexion(), $usuario, (string) $this->secret('Contraseña de esa persona'));
        } catch (LdapRecordException $e) {
            if (LdapDirectorio::esClaveInvalida($e)) {
                $this->error('✗ El directorio rechazó el DN o la contraseña (o la cuenta está bloqueada o vencida).');
                $this->line('  Si la contraseña es correcta, revisa LDAP_USER_DN: el DN armado tiene que ser el de la persona.');
            } else {
                $this->error('✗ No se pudo entrar: '.LdapDirectorio::detalle($e));
                $this->line('  Revisa LDAP_HOST, LDAP_PORT, el cifrado (LDAP_TLS / LDAP_STARTTLS) y que el servidor sea alcanzable desde aquí.');
            }

            return self::FAILURE;
        }

        if (! $entrada) {
            $this->error('✗ La contraseña está vacía: no se prueba (un bind sin clave sería anónimo).');

            return self::FAILURE;
        }

        $this->info('✓ Contraseña aceptada.');

        if (array_keys($entrada) === ['dn']) {
            $this->error("✗ Entró, pero no encontró su entrada buscando «{$directorio->atributoUsuario()}» = «{$usuario}». Revisa LDAP_USER_ATTRIBUTE y LDAP_BASE_DN.");

            return self::FAILURE;
        }

        $this->info('✓ Encontrado: '.$directorio->dn($entrada));

        return $this->revisarCorreo($directorio, $login, $entrada) ? self::SUCCESS : self::FAILURE;
    }

    /**
     * El correo de la entrada y las cuentas de BiblioUMAG que lo tienen; null si la entrada
     * no tiene correo.
     *
     * @param  array<string, mixed>  $entrada
     */
    private function revisarCorreo(LdapDirectorio $directorio, LoginUnificadoService $login, array $entrada): ?array
    {
        $correo = $directorio->correo($entrada);

        if (! $correo) {
            $atributos = collect(array_keys($entrada))->filter(fn ($clave) => is_string($clave) && ! in_array($clave, ['dn', 'count'], true) && ! str_contains($clave, 'password'))->sort()->join(', ');
            $this->error("✗ La entrada no tiene «{$directorio->atributoCorreo()}». Atributos que sí tiene: {$atributos}. Revisa LDAP_EMAIL_ATTRIBUTE.");

            return null;
        }

        $cuentas = $login->cuentasPorEmail($correo);
        $cuentas
            ? $this->info("✓ Correo «{$correo}»: corresponde a ".collect($cuentas)->map(fn ($c) => LoginUnificadoService::tipoDe($c) === 'staff' ? 'una cuenta del personal' : 'una cuenta de usuario')->join(' y ').' en BiblioUMAG.')
            : $this->warn("! Correo «{$correo}»: ninguna cuenta activa de BiblioUMAG lo tiene, así que el login la rechazaría.");

        return $cuentas;
    }
}
