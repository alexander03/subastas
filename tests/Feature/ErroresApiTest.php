<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErroresApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Ni con la depuración activa se deben ver detalles internos
        config(['app.debug' => true]);
    }

    public function test_los_errores_no_muestran_detalles_internos(): void
    {
        Route::get('api/prueba/registro', fn () => User::findOrFail(999999999));
        Route::get('api/prueba/fallo', function () {
            throw new RuntimeException('detalle interno');
        });
        Route::get('api/prueba/aviso', fn () => abort(422, 'Subasta finalizada'));
        Route::get('api/prueba/prohibido', fn () => abort(403));

        foreach ([
            'registro' => [404, 'El registro solicitado no existe.'],
            'fallo' => [500, 'Ocurrió un error en el servidor. Inténtelo de nuevo.'],
            'aviso' => [422, 'Subasta finalizada'],
            'prohibido' => [403, 'No tiene permiso para realizar esta acción.'],
            'no-existe' => [404, 'La ruta solicitada no existe.'],
        ] as $ruta => [$codigo, $mensaje]) {
            $this->get("api/prueba/$ruta")->assertStatus($codigo)
                ->assertExactJson(['status' => false, 'message' => $mensaje]);
        }

        $this->post('api/prueba/aviso')->assertStatus(405)
            ->assertExactJson(['status' => false, 'message' => 'Método no permitido para esta ruta.']);
    }
}
