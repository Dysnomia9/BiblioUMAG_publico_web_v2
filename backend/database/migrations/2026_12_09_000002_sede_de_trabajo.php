<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sede de trabajo (App\Support\Sedes): la que eligió cada sesión del personal y la
 * que queda en lo que se registra desde ella. Lo anterior queda sin sede.
 */
return new class extends Migration
{
    private const TABLAS = ['entradas', 'prestamos', 'reservas', 'reservas_libro', 'usos_sin_rut', 'bitacora'];

    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('sede', 30)->nullable();
        });

        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->string('sede', 30)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->dropIndex(['sede']);
                $table->dropColumn('sede');
            });
        }

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn('sede');
        });
    }
};
