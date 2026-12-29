<?php

namespace Tests\Feature;

use App\Models\Bien;
use App\Models\Empresa;
use App\Models\Etapa;
use App\Models\Proceso;
use App\Models\Producto;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use App\Providers\Contador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TiempoRestanteTest extends TestCase
{
    use DatabaseTransactions;

    public function test_sin_pujas_se_informa_cuanto_falta(): void
    {
        $proceso = Proceso::create(['nombre' => 'x', 'descripcion' => 'x', 'fechainicio' => now(), 'fechafin' => now()->addDay(), 'tipo' => 'Publica',
            'situacion' => 'P', 'modalidad' => 'Electrónica', 'tiempo' => 120, 'bases' => 'N', 'empresa_id' => Empresa::value('id')]);
        Etapa::create(['proceso_id' => $proceso->id, 'tipo' => '3', 'situacion' => 'P', 'fechainicio' => now()->subMinute(), 'fechafin' => now()->addHour()]);
        $bien = new Bien();
        $bien->forceFill(['proceso_id' => $proceso->id, 'producto_id' => Producto::value('id'), 'situacion' => 'P', 'valorreferencia' => 100, 'garantia' => 10])->save();

        Sanctum::actingAs(User::first());
        $this->getJson("/api/bien/{$bien->id}")->assertOk()->assertJsonPath('segundosrestantes', null);

        Event::fake([Contador::class]);
        $this->artisan('proceso:contador')->assertExitCode(0); // empieza sola
        $this->artisan('proceso:contador')->assertExitCode(0);

        // Sin pujas no hay cuenta regresiva en la sala, pero la API sí dice cuánto falta
        Event::assertNotDispatched(Contador::class, fn ($e) => $e->bien->id === $bien->id && $e->mensaje['mensaje'] === 'Conteo subasta');
        $this->assertGreaterThan(3500, $this->getJson("/api/bien/{$bien->id}")->assertOk()->json('segundosrestantes'));
    }
}
