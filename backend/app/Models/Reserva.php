<?php

namespace App\Models;

use App\Models\Concerns\RegistraSede;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Reserva extends Model
{
    use HasFactory, RegistraSede;

    protected $table = 'reservas';

    protected $fillable = [
        'sala_id',
        'usuario_id',
        'rut_usuario',
        'nombre_actividad',
        'descripcion_actividad',
        'cantidad_personas',
        'fecha',
        'hora_inicio',
        'hora_fin',
        'hora_fin_reservada',
        'estado',
        'prestado_por',
        'prestado_por_staff_id',
        'devuelto_por',
        'devuelto_por_staff_id',
        'hora_prestamo_real',
        'hora_devolucion_real',
        'via',
        // Las creadas juntas al repetir una reserva semana a semana (SalaController::repetirReserva).
        'serie',
    ];

    /**
     * Cada reserva guarda los minutos para presentarse que rigen para su día cuando se hace
     * (PeriodoPlazoSala::minutosPara()): si la biblioteca los cambia después, sigue valiendo
     * lo que se le dijo a ese grupo. Solo se recalculan si la reserva pasa a otro día.
     */
    protected static function booted(): void
    {
        static::saving(function (Reserva $reserva) {
            if (! $reserva->exists || $reserva->isDirty('fecha')) {
                $reserva->plazo_confirmacion_minutos = PeriodoPlazoSala::minutosPara($reserva->fecha);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'plazo_confirmacion_minutos' => 'integer',
            'hora_prestamo_real' => 'datetime',
            'hora_devolucion_real' => 'datetime',
        ];
    }

    public function sala()
    {
        return $this->belongsTo(Sala::class);
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function participantes()
    {
        return $this->belongsToMany(Usuario::class, 'reserva_participantes')->withTimestamps();
    }

    public function prestadoPorStaff()
    {
        return $this->belongsTo(Staff::class, 'prestado_por_staff_id')->withTrashed();
    }

    public function devueltoPorStaff()
    {
        return $this->belongsTo(Staff::class, 'devuelto_por_staff_id')->withTrashed();
    }

    /**
     * Plazo máximo para que el grupo se presente a confirmar la reserva: los minutos
     * que le tocaron (ver booted()) desde que comienza el tramo reservado, salvo que la reserva se haya creado
     * DESPUÉS de que el tramo ya empezó (ej. "Reservar ahora" a las 15:40 dentro de un
     * tramo 15:00-17:00 no debería pasar, pero por seguridad se toma el máximo entre
     * ambos), en cuyo caso el plazo corre desde el momento de la reserva, no desde el
     * inicio nominal del tramo (que ya pasó).
     * Las salas de Administración no tienen vencimiento por falta de confirmación.
     */
    public function plazoConfirmacion(): ?Carbon
    {
        // Administración confirma la asistencia manualmente, sin liberar la sala
        // por demora en el registro, tanto en reservas nuevas como ya existentes.
        if ($this->sala?->solo_administracion) {
            return null;
        }

        $inicioTramo = Carbon::parse($this->fecha->toDateString().' '.$this->hora_inicio);
        $base = $this->created_at->greaterThan($inicioTramo) ? $this->created_at : $inicioTramo;

        return $base->copy()->addMinutes($this->plazo_confirmacion_minutos);
    }

    public function mensajePlazoVencido(): string
    {
        $minutos = $this->plazo_confirmacion_minutos;

        return "El plazo de {$minutos} ".($minutos === 1 ? 'minuto' : 'minutos').' para confirmar esta reserva ya venció — la sala quedó liberada';
    }

    public function estaVencidaSinConfirmar(): bool
    {
        return $this->estado === 'activa'
            && ! $this->hora_prestamo_real
            && ($plazo = $this->plazoConfirmacion()) !== null
            && now()->greaterThan($plazo);
    }

    /** Minutos que dura el tramo reservado (hora_fin - hora_inicio). */
    public function duracionMinutos(): int
    {
        return Carbon::parse($this->hora_inicio)->diffInMinutes(Carbon::parse($this->hora_fin));
    }

    /** «Logia 3, 02/10/2026 de 10:00 a 12:00», así aparece la reserva en la bitácora. */
    public function descripcion(): string
    {
        $this->loadMissing('sala:id,nombre,solo_administracion');

        return ($this->sala?->nombre ?? 'Sala').', '.$this->fecha->format('d/m/Y')
            .' de '.substr($this->hora_inicio, 0, 5).' a '.substr($this->hora_fin, 0, 5);
    }
}
