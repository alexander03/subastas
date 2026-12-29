<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\CategoriaController;
use App\Http\Controllers\API\TipousuarioController;
use App\Http\Controllers\API\ProductoController;
use App\Http\Controllers\API\GrupomenuController;
use App\Http\Controllers\API\OpcionmenuController;
use App\Http\Controllers\API\AccesoController;
use App\Http\Controllers\API\LoginController;
use App\Http\Controllers\API\UbigeoController;
use App\Http\Controllers\API\UsuarioController;
use App\Http\Controllers\API\ProcesoController;
use App\Http\Controllers\API\BienController;
use App\Http\Controllers\API\EtapaController;
use App\Http\Controllers\API\InscripcionController;
use App\Http\Controllers\API\BasesController;
use App\Http\Controllers\API\CodeCheckController;
use App\Http\Controllers\API\ContactoController;
use App\Http\Controllers\API\ForgotPasswordController;
use App\Http\Controllers\API\ResetPasswordController;
use App\Http\Controllers\BidController;
use App\Http\Controllers\API\SliderController;
use App\Http\Controllers\API\EmpresaController;
use App\Http\Controllers\API\AccesoSubastaController;
use App\Http\Controllers\API\PermisoController;
/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

/*Route::middleware('auth:sanctum')->get('/authenticate', function (Request $request) {
    return $request->user();
});*/


Route::post('login', [LoginController::class, 'login']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('authenticate',[LoginController::class,'authenticate']);
    Route::post('logout', [LoginController::class, 'logout']);

    // Lectura: cualquier usuario autenticado. Escritura: según permiso (config/permisos.php)
    $recursos = [
        'categoria' => [CategoriaController::class, 'categorias'],
        'tipousuario' => [TipousuarioController::class, 'tipousuario'],
        'producto' => [ProductoController::class, 'productos'],
        'grupomenu' => [GrupomenuController::class, 'grupomenu'],
        'opcionmenu' => [OpcionmenuController::class, 'opcionmenu'],
        'acceso' => [AccesoController::class, 'tipousuario'],
        'proceso' => [ProcesoController::class, 'procesos'],
        'bien' => [BienController::class, 'subastas'],
        'etapa' => [EtapaController::class, 'procesos'],
        'slider' => [SliderController::class, 'slider'],
        'empresa' => [EmpresaController::class, 'empresa'],
    ];
    foreach ($recursos as $uri => [$controlador, $permiso]) {
        Route::apiResource($uri, $controlador)->only(['index', 'show']);
        // proceso se edita con proceso/update2
        $escritura = $uri === 'proceso' ? ['store', 'destroy'] : ['store', 'update', 'destroy'];
        Route::apiResource($uri, $controlador)->only($escritura)->middleware("permiso:$permiso");
    }

    Route::middleware('permiso:productos')->post('actualizar-producto/{producto}',[ProductoController::class,'actualizar']);
    Route::middleware('permiso:slider')->post('actualizar-slider/{slider}',[SliderController::class,'actualizar']);

    Route::middleware('permiso:tipousuario')->group(function () {
        Route::post('tipousuario/acceso',[TipousuarioController::class,'acceso']);
        Route::get('permiso',[PermisoController::class,'index'])->name('permiso.index');
        Route::get('tipousuario/{id}/permisos',[PermisoController::class,'porTipo'])->name('tipousuario.permisos');
    });

    Route::middleware('permiso:subastas')->group(function () {
        Route::post('bien/empezarSubasta', [BienController::class,'empezarSubasta'])->name('bien.empezarSubasta');
        Route::post('bien/aplazarSubasta', [BienController::class,'aplazarSubasta'])->name('bien.aplazarSubasta');
        Route::post('bien/empezarSubastaManual', [BienController::class,'empezarSubastaManual'])->name('bien.empezarSubastaManual');
        Route::post('bien/finalizarSubastaManual', [BienController::class,'finalizarSubastaManual'])->name('bien.finalizarSubastaManual');
        Route::post('bien/contadorSubastaManual', [BienController::class,'contadorSubastaManual'])->name('bien.contadorSubastaManual');
    });

    // Lista nombres de participantes: no es pública
    Route::middleware('permiso:subastas')->get('procesosListaParticipantesPDF',[ProcesoController::class,'listaParticipantesPDF'])->name('proceso.listaParticipantesPDF');

    Route::middleware('permiso:procesos')->group(function () {
        Route::post('proceso/store2', [ProcesoController::class,'store2'])->name('proceso.store2');
        Route::post('proceso/update2', [ProcesoController::class,'update2'])->name('proceso.update2');
        Route::apiResource('bases', BasesController::class)->only(['update', 'destroy']);
    });

    Route::apiResource('contacto', ContactoController::class)->middleware('permiso:contacto');

    Route::post('proceso/obtenerGanadorProceso', [ProcesoController::class,'obtenerGanadorProceso'])->name('proceso.obtenerGanadorProceso');
    // Propios del participante: el controlador comprueba el dueño
    Route::get('inscripcionesByUser',[InscripcionController::class,'inscripcionesByUser'])->name('inscripcion.byUser');
    Route::get('procesosPorUsuario/{id}',[ProcesoController::class,'obtenerProcesosDeUsuario'])->name('proceso.usuario');
    Route::apiResource('bases', BasesController::class)->only(['index', 'show', 'store']);
    Route::apiResource('inscripcion', InscripcionController::class);
    Route::post('actualizar-inscripcion/{id}',[InscripcionController::class,'actualizar']);
    Route::post('inscripcion/{id}/notificar',[InscripcionController::class,'notificar'])->middleware('throttle:10,1')->name('inscripcion.notificar');
    Route::apiResource('bids', BidController::class);
});

// Registro público (crear usuario). El resto de usuarios requiere token.
Route::post('usuario', [UsuarioController::class, 'store'])->name('usuario.store');
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('usuario', [UsuarioController::class, 'index'])->middleware('permiso:usuario')->name('usuario.index');
    Route::get('usuario/{usuario}', [UsuarioController::class, 'show'])->name('usuario.show');
    Route::match(['put', 'patch'], 'usuario/{usuario}', [UsuarioController::class, 'update'])->name('usuario.update');
    Route::delete('usuario/{usuario}', [UsuarioController::class, 'destroy'])->middleware('permiso:usuario')->name('usuario.destroy');
});
Route::get('subasta/verificarAcceso',[AccesoSubastaController::class,'verificar'])->name('subasta.verificarAcceso');
Route::get('instrucciones',[AccesoSubastaController::class,'instrucciones'])->name('instrucciones');
Route::get('distrito',[UbigeoController::class,'distrito']);
Route::get('provincia',[UbigeoController::class,'provincia']);
Route::get('departamento',[UbigeoController::class,'departamento']);

Route::get('proceso',[ProcesoController::class,'list'])->name('proceso.list');
Route::get('procesosUltimos', [ProcesoController::class,'obtenerProcesosUltimos'])->name('proceso.obtenerProcesosUltimos');

Route::post('usuario/store2', [UsuarioController::class, 'store2'])->name('usuario.store2');

 // Password reset routes
 Route::middleware('throttle:10,1')->group(function () {
     Route::post('password/email',  ForgotPasswordController::class);
     Route::post('password/code/check', CodeCheckController::class);
     Route::post('password/reset', ResetPasswordController::class);
 });

 Route::get('categoriaList',[CategoriaController::class,'list'])->name('categoria.list');
 Route::get('sliderList',[SliderController::class,'list'])->name('slider.list');
 Route::get('empresaList',[EmpresaController::class,'list'])->name('empresa.list');
 Route::get('procesosFiltroWeb',[ProcesoController::class,'obtenerFiltroWeb'])->name('proceso.obtenerFiltroWeb');
 Route::get('obtenerProceso',[ProcesoController::class,'obtenerProceso'])->name('proceso.obtenerProceso');
 Route::get('procesosListaPDF',[ProcesoController::class,'listaPDF'])->name('proceso.listaPDF');
 Route::get('procesosListaBienesPDF',[ProcesoController::class,'listaBienesPDF'])->name('proceso.listaBienesPDF');
 Route::get('procesosListaGanadoresPDF',[ProcesoController::class,'listaGanadorPDF'])->name('proceso.listaGanadorPDF');

 Route::post('contacto/guardar', [ContactoController::class,'store'])->name('contacto.guardar');