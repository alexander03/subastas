<?php

namespace Database\Seeders;

use App\Models\Bien;
use App\Models\Categoria;
use App\Models\Empresa;
use App\Models\Etapa;
use App\Models\Inscripcion;
use App\Models\Proceso;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Datos mínimos para correr las pruebas sobre una base vacía.
 */
class TestSeeder extends Seeder
{
    public function run()
    {
        $this->call(DatabaseSeeder::class);

        // Las pruebas copian al primer usuario: necesita todos los campos que se validan
        User::query()->update(['telefono' => '900000000', 'direccion' => 'x']);

        $categoria = Categoria::create(['nombre' => 'Vehículos', 'descripcion' => 'x']);
        foreach (['Producto A', 'Producto B'] as $nombre) {
            Producto::forceCreate(['nombre' => $nombre, 'descripcion' => 'x', 'valor' => 100, 'portada' => '', 'situacion' => 'A', 'categoria_id' => $categoria->id, 'distrito_id' => '140101']);
        }
        $empresa = Empresa::create(['ruc' => '20000000001', 'razonsocial' => 'Empresa de prueba', 'email' => 'empresa@test.invalid']);

        // Un proceso pasado con una inscripción: algunas pruebas parten de una ya existente
        $proceso = Proceso::forceCreate([
            'nombre' => 'Proceso base', 'descripcion' => 'x', 'fechainicio' => now()->subDays(10), 'fechafin' => now()->subDays(9),
            'tipo' => 'Publica', 'situacion' => 'P', 'modalidad' => 'Electrónica', 'tiempo' => 120, 'bases' => 'N', 'empresa_id' => $empresa->id,
        ]);
        $bien = Bien::forceCreate(['proceso_id' => $proceso->id, 'producto_id' => Producto::value('id'), 'situacion' => 'F', 'garantia' => 10, 'valorreferencia' => 100]);
        $etapa = Etapa::forceCreate(['proceso_id' => $proceso->id, 'tipo' => '2', 'situacion' => 'P', 'fechainicio' => now()->subDays(12), 'fechafin' => now()->subDays(11)]);
        Inscripcion::forceCreate(['fecha' => now()->subDays(11), 'situacion' => 'P', 'facturacion' => '', 'bien_id' => $bien->id, 'usuario_id' => User::value('id'), 'etapa_id' => $etapa->id]);
    }
}
