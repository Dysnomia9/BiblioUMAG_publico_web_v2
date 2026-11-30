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
 * en qué paso falla. No muestra ni guarda contraseñas.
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
        $correo = $directorio->correo($entrada);

        if (! $correo) {
            $atributos = collect(array_keys($entrada))->filter(fn ($clave) => is_string($clave) && ! in_array($clave, ['dn', 'count'], true) && ! str_contains($clave, 'password'))->sort()->join(', ');
            $this->error("✗ La entrada no tiene «{$directorio->atributoCorreo()}». Atributos que sí tiene: {$atributos}. Revisa LDAP_EMAIL_ATTRIBUTE.");

            return self::FAILURE;
        }

        $cuentas = $login->cuentasPorEmail($correo);
        $cuentas
            ? $this->info("✓ Correo «{$correo}»: corresponde a ".collect($cuentas)->map(fn ($c) => LoginUnificadoService::tipoDe($c) === 'staff' ? 'una cuenta del personal' : 'una cuenta de usuario')->join(' y ').' en BiblioUMAG.')
            : $this->warn("! Correo «{$correo}»: ninguna cuenta activa de BiblioUMAG lo tiene, así que el login la rechazaría.");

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
}
