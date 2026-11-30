<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LdapDirectorio;
use App\Services\LoginUnificadoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LdapRecord\LdapRecordException;

/**
 * Login LDAP institucional, en el login único (LoginView.vue). El directorio se consulta
 * con LdapDirectorio («search + bind»). Sin LDAP_HOST configurado responde 503 antes de
 * intentar conectar.
 *
 * Solo la clave rechazada de la persona (código LDAP 49) o un usuario que no existe se
 * contestan como «credenciales no coinciden» (422). Un servidor caído, la cuenta de
 * servicio mal configurada o un problema de cifrado son 503 y quedan en el log con el
 * detalle del servidor, para no confundirlos con una clave mal escrita.
 */
class LdapAuthController extends Controller
{
    private const NO_COINCIDEN = 'Las credenciales no coinciden con ningún registro.';

    private const SIN_SERVIDOR = 'No se pudo conectar con el servidor LDAP institucional. Intenta más tarde o entra con tu correo y contraseña.';

    public function __construct(private LoginUnificadoService $loginUnificado, private LdapDirectorio $directorio)
    {
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'usuario' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            // Con cuenta del personal y de usuario, la que eligió (ver LoginUnificadoService).
            'como' => ['nullable', Rule::in(['staff', 'usuario'])],
        ]);

        if (! $this->directorio->configurado()) {
            return response()->json(['message' => 'El login institucional (LDAP) todavía no está configurado.'], 503);
        }

        $conexion = $this->directorio->conexion();
        $usuario = trim($data['usuario']);

        try {
            $this->directorio->entrarComoServicio($conexion);
            $entrada = $this->directorio->buscar($conexion, $usuario);
        } catch (LdapRecordException $e) {
            Log::error('LDAP: falló la conexión con la cuenta de servicio o la búsqueda. '.LdapDirectorio::detalle($e));

            return response()->json(['message' => self::SIN_SERVIDOR], 503);
        }

        if (! $entrada) {
            throw ValidationException::withMessages(['usuario' => [self::NO_COINCIDEN]]);
        }

        try {
            $this->directorio->verificarClave($conexion, $entrada, $data['password']);
        } catch (LdapRecordException $e) {
            if (LdapDirectorio::esClaveInvalida($e)) {
                throw ValidationException::withMessages(['usuario' => [self::NO_COINCIDEN]]);
            }

            Log::error('LDAP: falló la verificación de la clave por un error del servidor. '.LdapDirectorio::detalle($e));

            return response()->json(['message' => self::SIN_SERVIDOR], 503);
        }

        $email = $this->directorio->correo($entrada);

        if (! $email) {
            Log::warning("LDAP: la entrada {$this->directorio->dn($entrada)} no tiene el atributo «{$this->directorio->atributoCorreo()}».");

            throw ValidationException::withMessages([
                'usuario' => ['Tu cuenta LDAP no tiene un correo asociado — contacta a un administrador.'],
            ]);
        }

        $resultado = $this->loginUnificado->resolver($this->loginUnificado->cuentasPorEmail($email), $data['como'] ?? null, 'LDAP');

        if (! $resultado) {
            throw ValidationException::withMessages([
                'usuario' => ['Tu cuenta institucional es válida, pero no está habilitada en Biblioteca UMAG. Contacta a un administrador.'],
            ]);
        }

        return response()->json(isset($resultado['token'])
            ? ['tipo' => $resultado['tipo'], 'token' => $resultado['token']]
            : $resultado);
    }
}
