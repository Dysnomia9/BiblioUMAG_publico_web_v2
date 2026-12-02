<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\Usuario;
use App\Services\LdapDirectorio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LdapRecord\LdapInterface;
use LdapRecord\Testing\LdapFake;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

/**
 * El login institucional contra un directorio simulado (LdapRecord\Testing\LdapFake): el
 * servidor contesta lo que cada prueba espera, sin un LDAP real. Además del caso feliz,
 * cubre que solo una clave rechazada (código 49) o un usuario inexistente se contesten
 * como credenciales inválidas (422): servidor caído o cuenta de servicio mala son 503.
 */
class LdapLoginTest extends TestCase
{
    use RefreshDatabase;

    private const SERVICIO = 'cn=biblioteca,ou=servicios,dc=umag,dc=cl';

    private const BASE = 'dc=umag,dc=cl';

    private const ANA = 'uid=ana,ou=personas,dc=umag,dc=cl';

    private LdapFake $ldap;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ldap.connections.default.hosts' => ['ldap.umag.prueba'],
            'ldap.connections.default.base_dn' => self::BASE,
            'ldap.connections.default.username' => self::SERVICIO,
            'ldap.connections.default.password' => 'clave-del-servicio',
            'ldap.attributes.user' => 'uid',
            'ldap.attributes.email' => 'mail',
        ]);

        $this->ldap = new LdapFake;
        $this->app->instance(LdapInterface::class, $this->ldap);
    }

    protected function tearDown(): void
    {
        $this->ldap->assertMinimumExpectationCounts();

        parent::tearDown();
    }

    /** El filtro tal como lo arma LdapRecord: el valor escapado byte a byte en hexadecimal. */
    private static function filtro(string $atributo, string $valor): string
    {
        return "({$atributo}=".preg_replace('/(..)/', '\\\\$1', bin2hex($valor)).')';
    }

    private function servicioEntra(): static
    {
        $this->ldap->expect(LdapFake::operation('bind')->with(self::SERVICIO, 'clave-del-servicio')->once()->andReturnResponse());

        return $this;
    }

    /** Lo que ldap_get_entries devolvería: atributos en minúscula, cada uno con 'count'. */
    private function directorioDevuelve(string $filtro, array $atributos = ['mail' => 'Ana.Perez@UMAG.cl']): static
    {
        $entrada = ['dn' => self::ANA, 'count' => 0];
        foreach ($atributos as $nombre => $valor) {
            $entrada[$nombre] = ['count' => 1, 0 => $valor];
            $entrada[$entrada['count']++] = $nombre;
        }

        $this->ldap->expect(LdapFake::operation('search')
            ->with(self::BASE, $filtro)
            ->once()
            ->andReturn(['count' => 1, 0 => $entrada]));

        return $this;
    }

    private function directorioNoEncuentra(string $filtro): static
    {
        $this->ldap->expect(LdapFake::operation('search')->with(self::BASE, $filtro)->once()->andReturn(['count' => 0]));

        return $this;
    }

    private function claveDeAna(string $clave, int $codigo = 0): static
    {
        $bind = LdapFake::operation('bind')->with(self::ANA, $clave)->once();
        $codigo === 0
            ? $bind->andReturnResponse()
            : $bind->andReturnErrorResponse($codigo)->andReturnError($codigo, $codigo === 49 ? 'Invalid credentials' : "Error {$codigo}");
        $this->ldap->expect($bind);

        return $this;
    }

    private function entrar(string $usuario = 'ana', string $clave = 'clave-de-ana', array $extra = [])
    {
        return $this->postJson('/api/auth/ldap/login', ['usuario' => $usuario, 'password' => $clave, ...$extra]);
    }

    public function test_con_usuario_y_clave_correctos_entra_a_la_cuenta_de_ese_correo(): void
    {
        $usuario = Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'))->claveDeAna('clave-de-ana');

        $token = $this->entrar()->assertOk()->assertJsonPath('tipo', 'usuario')->json('token');

        $this->assertNotEmpty($token);
        $this->getJson('/api/auth/usuario/me', ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('id', $usuario->id);
    }

    public function test_con_cuenta_del_personal_y_de_usuario_pregunta_con_cual_entra(): void
    {
        Staff::factory()->create(['email' => 'ana.perez@umag.cl']);
        Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'))->claveDeAna('clave-de-ana');

        $this->entrar()->assertOk()->assertJsonPath('elegir.0.tipo', 'staff')->assertJsonMissingPath('token');
    }

    public function test_la_clave_rechazada_por_el_directorio_es_credencial_invalida(): void
    {
        Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'))->claveDeAna('mala', 49);

        $this->entrar(clave: 'mala')->assertStatus(422)->assertJsonPath('errors.usuario.0', 'Las credenciales no coinciden con ningún registro.');
    }

    public function test_un_usuario_que_no_esta_en_el_directorio_es_credencial_invalida(): void
    {
        $this->servicioEntra()->directorioNoEncuentra(self::filtro('uid', 'nadie'));

        $this->entrar('nadie')->assertStatus(422)->assertJsonPath('errors.usuario.0', 'Las credenciales no coinciden con ningún registro.');
    }

    public function test_el_asterisco_se_busca_literal_y_no_como_comodin(): void
    {
        $this->servicioEntra()->directorioNoEncuentra(self::filtro('uid', '*'));

        $this->entrar('*')->assertStatus(422);
    }

    /** Con LDAP_USER_ATTRIBUTE=uid,employeeNumber se puede entrar con el usuario o con el RUT. */
    public function test_con_varios_atributos_entra_con_el_usuario_o_con_el_rut(): void
    {
        config(['ldap.attributes.user' => 'uid, employeeNumber']);
        $usuario = Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);

        $this->servicioEntra()->directorioDevuelve('(|'.self::filtro('uid', 'ana').self::filtro('employeenumber', 'ana').')')->claveDeAna('clave-de-ana');
        $this->entrar('ana')->assertOk()->assertJsonPath('tipo', 'usuario');

        // El RUT con puntos también se busca sin ellos, que es como lo guarda el directorio.
        $this->servicioEntra()->directorioDevuelve('(|'
            .self::filtro('uid', '8.345.323-k').self::filtro('uid', '8345323-K')
            .self::filtro('employeenumber', '8.345.323-k').self::filtro('employeenumber', '8345323-K').')')->claveDeAna('clave-de-ana');
        $this->entrar('8.345.323-k')->assertOk()->assertJsonPath('tipo', 'usuario');
    }

    public function test_el_rut_se_normaliza_solo_si_tiene_forma_de_rut(): void
    {
        Assert::assertSame('8345323-6', LdapDirectorio::rut('8.345.323-6'));
        Assert::assertSame('8345323-6', LdapDirectorio::rut('83453236'));
        Assert::assertSame('12345678-K', LdapDirectorio::rut(' 12.345.678-k '));
        Assert::assertNull(LdapDirectorio::rut('emunoz'));
        Assert::assertNull(LdapDirectorio::rut('ana.perez@umag.cl'));
    }

    public function test_el_servidor_caido_no_se_confunde_con_una_clave_mala(): void
    {
        $this->ldap->expect(LdapFake::operation('bind')->once()->andReturnErrorResponse(-1)->andReturnError(-1, "Can't contact LDAP server"));

        $this->entrar()->assertStatus(503)->assertJsonPath('message', fn ($m) => str_contains($m, 'No se pudo conectar'));
    }

    public function test_la_cuenta_de_servicio_rechazada_es_un_error_del_servidor_y_no_de_la_persona(): void
    {
        $this->ldap->expect(LdapFake::operation('bind')->with(self::SERVICIO, 'clave-del-servicio')->once()
            ->andReturnErrorResponse(49)->andReturnError(49, 'Invalid credentials'));

        $this->entrar()->assertStatus(503);
    }

    public function test_un_error_del_servidor_al_verificar_la_clave_es_503(): void
    {
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'))->claveDeAna('clave-de-ana', 52);

        $this->entrar()->assertStatus(503);
    }

    public function test_el_atributo_de_correo_configurado_con_mayusculas_igual_se_encuentra(): void
    {
        config(['ldap.attributes.user' => 'sAMAccountName', 'ldap.attributes.email' => 'userPrincipalName']);
        Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->servicioEntra()
            ->directorioDevuelve(self::filtro('samaccountname', 'ana'), ['samaccountname' => 'ana', 'userprincipalname' => 'ana.perez@umag.cl'])
            ->claveDeAna('clave-de-ana');

        $this->entrar()->assertOk()->assertJsonPath('tipo', 'usuario');
    }

    /** Vacíos: se entra con el usuario (uid), no con el correo, y el correo se lee de «mail». */
    public function test_los_atributos_vacios_vuelven_a_uid_y_mail(): void
    {
        config(['ldap.attributes.user' => '', 'ldap.attributes.email' => ' ']);
        Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'), ['uid' => 'ana', 'mail' => 'ana.perez@umag.cl'])->claveDeAna('clave-de-ana');

        $this->entrar('ana')->assertOk();
    }

    public function test_sin_correo_en_el_directorio_lo_dice(): void
    {
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'), ['uid' => 'ana'])->claveDeAna('clave-de-ana');

        $this->entrar()->assertStatus(422)->assertJsonPath('errors.usuario.0', fn ($m) => str_contains($m, 'no tiene un correo'));
    }

    public function test_cuenta_valida_en_el_directorio_pero_sin_cuenta_en_biblioumag(): void
    {
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'))->claveDeAna('clave-de-ana');

        $this->entrar()->assertStatus(422)->assertJsonPath('errors.usuario.0', fn ($m) => str_contains($m, 'no está habilitada'));
    }

    public function test_ldap_probar_recorre_los_pasos_sin_mostrar_la_clave(): void
    {
        Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'))->claveDeAna('clave-de-ana');

        $this->artisan('ldap:probar', ['usuario' => 'ana', '--clave' => true])
            ->expectsQuestion('Contraseña de esa persona', 'clave-de-ana')
            ->expectsOutputToContain('Conectado con la cuenta de servicio')
            ->expectsOutputToContain(self::ANA)
            ->expectsOutputToContain('una cuenta de usuario')
            ->expectsOutputToContain('Contraseña aceptada')
            ->assertSuccessful();
    }

    public function test_ldap_probar_distingue_la_cuenta_de_servicio_mala(): void
    {
        $this->ldap->expect(LdapFake::operation('bind')->once()->andReturnErrorResponse(49)->andReturnError(49, 'Invalid credentials'));

        $this->artisan('ldap:probar')
            ->expectsOutputToContain('revisa LDAP_BIND_USERNAME y LDAP_BIND_PASSWORD')
            ->assertFailed();
    }

    /** Sin cuenta de servicio y con plantilla de DN: el login entra directo como la persona. */
    private function modoDirecto(): static
    {
        config([
            'ldap.connections.default.username' => '',
            'ldap.connections.default.password' => '',
            'ldap.user_dn' => 'uid={usuario},ou=personas,dc=umag,dc=cl',
        ]);

        return $this;
    }

    public function test_modo_directo_entra_con_su_clave_sin_cuenta_de_servicio(): void
    {
        Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->modoDirecto()->claveDeAna('clave-de-ana')->directorioDevuelve(self::filtro('uid', 'ana'));

        $this->entrar()->assertOk()->assertJsonPath('tipo', 'usuario');
        $this->assertTrue((new LdapDirectorio)->modoDirecto());
    }

    public function test_modo_directo_la_clave_mala_es_credencial_invalida(): void
    {
        $this->modoDirecto()->claveDeAna('mala', 49);

        $this->entrar(clave: 'mala')->assertStatus(422)->assertJsonPath('errors.usuario.0', 'Las credenciales no coinciden con ningún registro.');
    }

    public function test_modo_directo_rechaza_nombres_que_alterarian_el_dn_sin_tocar_el_servidor(): void
    {
        // Sin expectativas en el LdapFake: cualquier bind o búsqueda haría fallar la prueba.
        $this->modoDirecto();

        foreach (['ana,ou=admins', 'uid=ana', 'ana\\2c', 'ana)(uid=*', 'ana perez'] as $nombre) {
            $this->entrar($nombre)->assertStatus(422)->assertJsonPath('errors.usuario.0', 'Las credenciales no coinciden con ningún registro.');
            $this->assertNull((new LdapDirectorio)->dnDeUsuario($nombre), $nombre);
        }

        $this->assertSame('uid=ana.perez-2@umag,ou=personas,dc=umag,dc=cl', (new LdapDirectorio)->dnDeUsuario('ana.perez-2@umag'));
    }

    public function test_modo_directo_con_el_servidor_caido_es_503(): void
    {
        $this->modoDirecto();
        $this->ldap->expect(LdapFake::operation('bind')->once()->andReturnErrorResponse(-1)->andReturnError(-1, "Can't contact LDAP server"));

        $this->entrar()->assertStatus(503);
    }

    public function test_modo_directo_si_no_puede_leer_su_entrada_dice_que_no_tiene_correo(): void
    {
        $this->modoDirecto()->claveDeAna('clave-de-ana')->directorioNoEncuentra(self::filtro('uid', 'ana'));

        $this->entrar()->assertStatus(422)->assertJsonPath('errors.usuario.0', fn ($m) => str_contains($m, 'no tiene un correo'));
    }

    public function test_modo_directo_nunca_hace_bind_con_clave_vacia(): void
    {
        // Sin expectativas en el LdapFake: cualquier bind o búsqueda haría fallar la prueba.
        $this->modoDirecto();
        $directorio = new LdapDirectorio;

        $this->assertNull($directorio->entrarComoPersona($directorio->conexion(), 'ana', ''));
    }

    public function test_con_cuenta_de_servicio_configurada_la_plantilla_de_dn_se_ignora(): void
    {
        config(['ldap.user_dn' => 'uid={usuario},ou=otra,dc=umag,dc=cl']);
        Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->servicioEntra()->directorioDevuelve(self::filtro('uid', 'ana'))->claveDeAna('clave-de-ana');

        $this->assertFalse((new LdapDirectorio)->modoDirecto());
        $this->entrar()->assertOk();
    }

    public function test_ldap_probar_en_modo_directo_entra_como_la_persona(): void
    {
        Usuario::factory()->create(['email' => 'ana.perez@umag.cl']);
        $this->modoDirecto()->claveDeAna('clave-de-ana')->directorioDevuelve(self::filtro('uid', 'ana'));

        $this->artisan('ldap:probar', ['usuario' => 'ana', '--clave' => true])
            ->expectsOutputToContain('Modo directo')
            ->expectsOutputToContain('DN: '.self::ANA)
            ->expectsQuestion('Contraseña de esa persona', 'clave-de-ana')
            ->expectsOutputToContain('Contraseña aceptada')
            ->expectsOutputToContain('una cuenta de usuario')
            ->assertSuccessful();
    }

    public function test_ldap_probar_en_modo_directo_sin_clave_explica_que_la_necesita(): void
    {
        $this->modoDirecto();

        $this->artisan('ldap:probar', ['usuario' => 'ana'])
            ->expectsOutputToContain('agrega --clave')
            ->assertSuccessful();
    }

    public function test_ldap_probar_en_modo_directo_con_clave_mala_sugiere_revisar_la_plantilla(): void
    {
        $this->modoDirecto()->claveDeAna('mala', 49);

        $this->artisan('ldap:probar', ['usuario' => 'ana', '--clave' => true])
            ->expectsQuestion('Contraseña de esa persona', 'mala')
            ->expectsOutputToContain('revisa LDAP_USER_DN')
            ->assertFailed();
    }

    /** Como las deja Docker Compose sin valor: definidas pero vacías. */
    public function test_la_configuracion_con_variables_vacias_usa_los_valores_por_defecto(): void
    {
        $leer = function (array $variables): array {
            $antes = [];
            foreach ($variables as $nombre => $valor) {
                $antes[$nombre] = $_SERVER[$nombre] ?? null;
                $_SERVER[$nombre] = $_ENV[$nombre] = $valor;
            }
            try {
                return require config_path('ldap.php');
            } finally {
                foreach ($antes as $nombre => $valor) {
                    if ($valor === null) {
                        unset($_SERVER[$nombre], $_ENV[$nombre]);
                    } else {
                        $_SERVER[$nombre] = $_ENV[$nombre] = $valor;
                    }
                }
            }
        };

        $vacias = $leer(['LDAP_PORT' => '', 'LDAP_TLS' => 'false', 'LDAP_USER_ATTRIBUTE' => '', 'LDAP_EMAIL_ATTRIBUTE' => '']);
        Assert::assertSame(389, $vacias['connections']['default']['port']);
        Assert::assertSame(['user' => 'uid', 'email' => 'mail'], $vacias['attributes']);

        $ldaps = $leer(['LDAP_PORT' => '', 'LDAP_TLS' => 'true']);
        Assert::assertSame(636, $ldaps['connections']['default']['port']);
        Assert::assertTrue($ldaps['connections']['default']['use_tls']);
        Assert::assertFalse($ldaps['connections']['default']['use_starttls']);

        Assert::assertSame(3269, $leer(['LDAP_PORT' => '3269', 'LDAP_TLS' => 'true'])['connections']['default']['port']);
    }
}
