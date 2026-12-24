<?php

use App\Models\Acceso;
use App\Models\Opcionmenu;
use App\Models\Tipousuario;
use Database\Seeders\PermisoSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AddPermisosATipousuarios extends Migration
{
    public function up()
    {
        Schema::table('tipousuarios', function (Blueprint $table) {
            $table->boolean('es_administrador')->default(false)->after('nombre');
            $table->boolean('es_registro')->default(false)->after('es_administrador');
        });

        // En una instalación vacía lo hace DatabaseSeeder
        if (!Tipousuario::query()->exists()) {
            return;
        }

        (new PermisoSeeder())->run();

        // Quien se registra es participante: no puede conservar permisos de gestión
        $opciones = Opcionmenu::whereIn('ruta', array_keys(config('permisos')))->pluck('id');
        $sobran = Acceso::whereIn('opcionmenu_id', $opciones)
            ->whereIn('tipousuario_id', Tipousuario::where('es_registro', true)->pluck('id'));
        Log::info('Accesos retirados al tipo de registro: ' . $sobran->get(['tipousuario_id', 'opcionmenu_id'])->toJson());
        $sobran->delete();
    }

    public function down()
    {
        Schema::table('tipousuarios', function (Blueprint $table) {
            $table->dropColumn(['es_administrador', 'es_registro']);
        });
    }
}
