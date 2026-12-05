<?php

namespace Tests\Feature;

use App\Models\Sala;
use App\Models\Staff;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Desde el portal las salas se reservan solo desde que abre la biblioteca: nadie toma a
 * medianoche las salas del día que empieza. El mesón sigue sin esa restricción.
 */
class SalaPortalAntesDeAbrirTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reserva(array $ruts): array
    {
        return [
            'sala_id' => Sala::factory()->create()->id,
            'fecha' => '2026-07-10',
            'hora_inicio' => '10:00',
            'hora_fin' => '11:00',
            'cantidad_personas' => count($ruts),
            'ruts' => $ruts,
        ];
    }

    public function test_el_portal_no_reserva_antes_de_la_apertura(): void
    {
        Carbon::setTestNow('2026-07-10 00:05:00'); // viernes, abre a las 08:00
        $grupo = Usuario::factory()->count(2)->create();
        Sanctum::actingAs($grupo[0]);

        $this->postJson('/api/mi/reservas', $this->reserva($grupo->pluck('rut')->all()))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Las salas se reservan desde las 08:00, cuando abre la biblioteca.');

        $this->getJson('/api/mi/salas')->assertOk()
            ->assertJsonPath('antes_de_abrir.abre', '08:00');
    }

    public function test_el_portal_reserva_desde_la_apertura(): void
    {
        Carbon::setTestNow('2026-07-10 08:00:00');
        $grupo = Usuario::factory()->count(2)->create();
        Sanctum::actingAs($grupo[0]);

        $this->getJson('/api/mi/salas')->assertOk()->assertJsonPath('antes_de_abrir', null);
        $this->postJson('/api/mi/reservas', $this->reserva($grupo->pluck('rut')->all()))->assertCreated();
    }

    public function test_el_sabado_espera_su_propia_apertura(): void
    {
        Carbon::setTestNow('2026-07-11 08:30:00'); // sábado, abre a las 09:00
        $grupo = Usuario::factory()->count(2)->create();
        Sanctum::actingAs($grupo[0]);

        $this->postJson('/api/mi/reservas', ['fecha' => '2026-07-11'] + $this->reserva($grupo->pluck('rut')->all()))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Las salas se reservan desde las 09:00, cuando abre la biblioteca.');
    }

    public function test_el_meson_puede_reservar_antes_de_la_apertura(): void
    {
        Carbon::setTestNow('2026-07-10 07:00:00');
        Sanctum::actingAs(Staff::factory()->create());
        $ruts = Usuario::factory()->count(2)->create()->pluck('rut')->all();

        $this->postJson('/api/reservas', $this->reserva($ruts))->assertCreated();
    }
}
