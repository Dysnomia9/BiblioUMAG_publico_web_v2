<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Entrada;
use App\Models\Staff;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SedeTrabajoTest extends TestCase
{
    use RefreshDatabase;

    /** Una sesión real (token), como la que deja el login: la sede se guarda en ella. */
    private function sesion(?Staff $staff = null): array
    {
        $staff ??= Staff::factory()->create(['rol' => 'admin']);

        return ['Authorization' => 'Bearer '.$staff->createToken('staff-token')->plainTextToken];
    }

    public function test_la_sesion_parte_sin_sede_y_la_elige(): void
    {
        $sesion = $this->sesion();

        $this->getJson('/api/auth/me', $sesion)->assertOk()->assertJsonPath('sede', null);
        $this->patchJson('/api/auth/sede', ['sede' => 'hcm'], $sesion)->assertOk()->assertJsonPath('sede', 'hcm');
        $this->getJson('/api/auth/me', $sesion)->assertJsonPath('sede', 'hcm');

        $this->assertDatabaseHas('bitacora', ['accion' => 'sesion.sede', 'sede' => 'hcm']);
    }

    public function test_no_acepta_un_lugar_que_no_existe(): void
    {
        $this->patchJson('/api/auth/sede', ['sede' => 'marte'], $this->sesion())->assertStatus(422);
    }

    public function test_cada_sesion_tiene_su_propia_sede(): void
    {
        $staff = Staff::factory()->create(['rol' => 'admin']);
        $computador1 = $this->sesion($staff);
        $computador2 = $this->sesion($staff);

        // Entre peticiones se olvida la sesión ya resuelta, como entre dos computadores.
        $this->patchJson('/api/auth/sede', ['sede' => 'puerto_natales'], $computador1)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->patchJson('/api/auth/sede', ['sede' => 'cadi'], $computador2)->assertOk();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/auth/me', $computador1)->assertJsonPath('sede', 'puerto_natales');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me', $computador2)->assertJsonPath('sede', 'cadi');
    }

    public function test_lo_registrado_queda_con_la_sede_y_se_filtra_en_reportes_y_registro(): void
    {
        // Una entrada anterior a las sedes: sin sede.
        Entrada::factory()->create(['fecha_hora_entrada' => now()]);
        $this->assertNull(Entrada::value('sede'));

        $sesion = $this->sesion();
        $this->patchJson('/api/auth/sede', ['sede' => 'hcm'], $sesion)->assertOk();

        $usuario = Usuario::factory()->create();
        $this->postJson('/api/entrada', ['rut' => $usuario->rut], $sesion)->assertCreated()->assertJsonPath('sede', 'hcm');

        $this->assertSame('hcm', Bitacora::where('accion', 'entradas.registrar')->value('sede'));

        $hoy = now()->toDateString();
        $this->getJson("/api/reportes/resumen?tab=ingresos&periodo=dia&fecha={$hoy}&sede=hcm", $sesion)->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/api/reportes/resumen?tab=ingresos&periodo=dia&fecha={$hoy}&sede=cadi", $sesion)->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/reportes/resumen?tab=ingresos&periodo=dia&fecha={$hoy}", $sesion)->assertOk()->assertJsonPath('total', 2);
        $this->getJson("/api/reportes/resumen?tab=ingresos&periodo=dia&fecha={$hoy}&sede=sin_sede", $sesion)->assertOk()->assertJsonPath('total', 1);

        $this->getJson('/api/registro-absoluto?tipo[]=entrada&sede=hcm', $sesion)->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('operaciones.0.sede', 'Biblioteca HCM');
        $this->getJson('/api/registro-absoluto?tipo[]=entrada', $sesion)->assertOk()->assertJsonPath('total', 2);

        $this->getJson('/api/bitacora?modulo[]=entradas&sede=hcm', $sesion)->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('acciones.0.sede', 'Biblioteca HCM');
    }
}
