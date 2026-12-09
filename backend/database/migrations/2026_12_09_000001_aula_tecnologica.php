<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** «Aula Tecnología» pasa a llamarse «Aula Tecnológica» (mismo id, código ATEC y reservas). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('salas')->where('codigo', 'ATEC')->where('nombre', 'Aula Tecnología')
            ->update(['nombre' => 'Aula Tecnológica', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('salas')->where('codigo', 'ATEC')->where('nombre', 'Aula Tecnológica')
            ->update(['nombre' => 'Aula Tecnología', 'updated_at' => now()]);
    }
};
