<?php

namespace Tests\Feature;

use App\Models\Acceso;
use App\Models\Opcionmenu;
use App\Models\Tipousuario;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Corre contra db_subastas_test (copia ya migrada). Cada test se revierte.
 */
class PermisosTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.mysql.database');
        if (!Str::endsWith($base, '_test')) {
            $this->fail("Los tests no pueden correr contra la base '$base'.");
        }
    }

    private function opcion(string $clave): int
    {
        return Opcionmenu::where('ruta', $clave)->value('id');
    }

    private function tipo(array $claves = []): Tipousuario
    {
        $tipo = Tipousuario::create(['nombre' => 'test ' . Str::random(8)]);
        foreach ($claves as $clave) {
            Acceso::create(['tipousuario_id' => $tipo->id, 'opcionmenu_id' => $this->opcion($clave)]);
        }

        return $tipo;
    }

    private function usuarioDeTipo(int $tipoId): User
    {
        $usuario = User::first()->replicate();
        $usuario->email = Str::random(12) . '@test.invalid';
        $usuario->password = 'secreto123';
        $usuario->tipousuario_id = $tipoId;
        $usuario->save();

        return $usuario;
    }

    private function con(array $claves = []): User
    {
        return $this->usuarioDeTipo($this->tipo($claves)->id);
    }

    private function admin(): User
    {
        return $this->usuarioDeTipo(Tipousuario::where('es_administrador', true)->value('id'));
    }

    private function registro(): int
    {
        return Tipousuario::where('es_registro', true)->value('id');
    }

    private function como(User $usuario): self
    {
        Sanctum::actingAs($usuario->fresh());

        return $this;
    }

    private function datosNuevo(array $extra = []): array
    {
        return $extra + ['nombres' => 'Nuevo', 'email' => Str::random(12) . '@test.invalid', 'password' => 'secreto123'] + User::first()->only([
            'apellidopaterno', 'apellidomaterno', 'dni', 'telefono', 'direccion', 'distrito_id', 'fechanacimiento',
        ]);
    }

    /** [método, uri, clave] de cada ruta con middleware permiso: */
    private function rutasProtegidas(): array
    {
        $rutas = [];
        foreach (Route::getRoutes() as $ruta) {
            foreach ($ruta->gatherMiddleware() as $m) {
                if (is_string($m) && Str::startsWith($m, 'permiso:')) {
                    $uri = '/' . preg_replace('/\{[^}]+\}/', '999999999', $ruta->uri());
                    $rutas[] = [$ruta->methods()[0], $uri, Str::after($m, 'permiso:')];
                }
            }
        }

        return $rutas;
    }

    public function test_diccionario_y_tipos_del_sistema(): void
    {
        foreach (array_keys(config('permisos')) as $clave) {
            $this->assertSame(1, Opcionmenu::where('ruta', $clave)->count(), "opcionmenu de $clave");
        }
        $this->assertEqualsCanonicalizing(array_keys(config('permisos')), $this->admin()->permisos());
        $this->assertSame([], $this->usuarioDeTipo($this->registro())->permisos());
    }

    public function test_sin_token_las_rutas_protegidas_responden_401(): void
    {
        $rutas = $this->rutasProtegidas();
        $this->assertNotEmpty($rutas);
        foreach ($rutas as [$metodo, $uri]) {
            $this->assertSame(401, $this->json($metodo, $uri)->status(), "$metodo $uri");
        }
    }

    public function test_cada_ruta_exige_exactamente_su_permiso(): void
    {
        $claves = array_keys(config('permisos'));
        $sinNada = $this->usuarioDeTipo($this->registro());
        $admin = $this->admin();
        $solo = $resto = [];
        foreach ($claves as $clave) {
            $solo[$clave] = $this->con([$clave]);
            $resto[$clave] = $this->con(array_values(array_diff($claves, [$clave])));
        }

        foreach ($this->rutasProtegidas() as [$metodo, $uri, $clave]) {
            $this->assertContains($clave, $claves, "Clave fuera del diccionario en $uri");
            $this->assertSame(403, $this->como($sinNada)->json($metodo, $uri)->status(), "sin permisos: $metodo $uri");
            $this->assertSame(403, $this->como($resto[$clave])->json($metodo, $uri)->status(), "todos menos $clave: $metodo $uri");
            $this->assertNotSame(403, $this->como($solo[$clave])->json($metodo, $uri)->status(), "solo $clave: $metodo $uri");
            $this->assertNotSame(403, $this->como($admin)->json($metodo, $uri)->status(), "admin: $metodo $uri");
        }
    }

    public function test_el_participante_puede_leer(): void
    {
        $this->como($this->usuarioDeTipo($this->registro()));
        foreach (['categoria', 'producto', 'proceso', 'grupomenu', 'opcionmenu', 'tipousuario'] as $uri) {
            $this->assertNotSame(403, $this->getJson("/api/$uri")->status(), $uri);
        }
    }

    public function test_el_registro_publico_no_permite_elegir_tipo(): void
    {
        foreach (['/api/usuario', '/api/usuario/store2'] as $uri) {
            foreach ([Tipousuario::where('es_administrador', true)->value('id'), $this->tipo(['usuario'])->id, null] as $pedido) {
                $datos = $this->datosNuevo(['tipousuario_id' => $pedido]);
                $this->postJson($uri, $datos)->assertOk();
                $this->assertEquals($this->registro(), User::where('email', $datos['email'])->value('tipousuario_id'), "$uri pidiendo $pedido");
            }
        }
    }

    public function test_el_registro_publico_funciona_aunque_su_tipo_tenga_permisos(): void
    {
        Acceso::create(['tipousuario_id' => $this->registro(), 'opcionmenu_id' => $this->opcion('productos')]);
        $this->postJson('/api/usuario', $this->datosNuevo())->assertOk();
    }

    public function test_gestor_de_usuarios_no_toca_a_administradores(): void
    {
        $gestor = $this->con(['usuario']);
        $admin = $this->admin();
        $otro = $this->usuarioDeTipo($this->registro());
        $this->como($gestor);

        $this->postJson('/api/usuario', $this->datosNuevo(['tipousuario_id' => $admin->tipousuario_id]))->assertForbidden();
        $this->putJson("/api/usuario/{$otro->id}", ['tipousuario_id' => $admin->tipousuario_id])->assertForbidden();
        $this->putJson("/api/usuario/{$admin->id}", ['password' => 'otra-clave'])->assertForbidden();
        $this->deleteJson("/api/usuario/{$admin->id}")->assertForbidden();
    }

    public function test_gestor_de_usuarios_no_supera_sus_propios_permisos(): void
    {
        $gestor = $this->con(['usuario']);
        $superior = $this->con(['usuario', 'subastas']);
        $otro = $this->usuarioDeTipo($this->registro());
        $this->como($gestor);

        $this->postJson('/api/usuario', $this->datosNuevo(['tipousuario_id' => $superior->tipousuario_id]))->assertForbidden();
        $this->putJson("/api/usuario/{$otro->id}", ['tipousuario_id' => $superior->tipousuario_id])->assertForbidden();
        $this->putJson("/api/usuario/{$superior->id}", ['password' => 'otra-clave'])->assertForbidden();
        $this->deleteJson("/api/usuario/{$superior->id}")->assertForbidden();
        // Sí gestiona a quien está a su nivel o por debajo
        $this->putJson("/api/usuario/{$otro->id}", ['nombres' => 'Cambiado'])->assertOk();
        $this->putJson("/api/usuario/{$otro->id}", ['tipousuario_id' => $gestor->tipousuario_id])->assertOk();
    }

    public function test_nadie_cambia_su_propio_tipo(): void
    {
        foreach ([$this->usuarioDeTipo($this->registro()), $this->con(['usuario'])] as $usuario) {
            $propio = $usuario->tipousuario_id;
            $this->como($usuario)->putJson("/api/usuario/{$usuario->id}", ['tipousuario_id' => $this->tipo()->id])->assertOk();
            $this->assertEquals($propio, $usuario->fresh()->tipousuario_id);
        }
    }

    public function test_sin_permiso_no_se_ve_ni_edita_a_otro_usuario(): void
    {
        $uno = $this->usuarioDeTipo($this->registro());
        $otro = $this->usuarioDeTipo($this->registro());
        $this->como($uno);
        $this->getJson("/api/usuario/{$otro->id}")->assertForbidden();
        $this->putJson("/api/usuario/{$otro->id}", ['nombres' => 'x'])->assertForbidden();
        $this->getJson("/api/usuario/{$uno->id}")->assertOk();
    }

    public function test_gestor_de_tipos_no_reparte_lo_que_no_tiene(): void
    {
        $gestor = $this->con(['tipousuario']);
        $destino = $this->tipo();
        $adminTipo = Tipousuario::where('es_administrador', true)->value('id');
        $this->como($gestor);

        $this->postJson('/api/tipousuario/acceso', ['id' => $destino->id, 'accesos' => [$this->opcion('subastas')]])->assertForbidden();
        $this->postJson('/api/tipousuario/acceso', ['id' => $gestor->tipousuario_id, 'accesos' => [$this->opcion('tipousuario'), $this->opcion('usuario')]])->assertForbidden();
        $this->postJson('/api/tipousuario/acceso', ['id' => $adminTipo, 'accesos' => []])->assertForbidden();
        $this->postJson('/api/acceso', ['tipousuario_id' => $destino->id, 'opcionmenu_id' => $this->opcion('subastas')])->assertForbidden();
        $this->postJson('/api/tipousuario/acceso', ['id' => $destino->id, 'accesos' => [$this->opcion('tipousuario')]])->assertOk();
    }

    public function test_gestor_de_tipos_no_quita_lo_que_no_tiene(): void
    {
        $destino = $this->tipo(['subastas']);
        $acceso = Acceso::where('tipousuario_id', $destino->id)->first();
        $this->como($this->con(['tipousuario']));

        $this->deleteJson("/api/acceso/{$acceso->id}")->assertForbidden();
        $this->postJson('/api/tipousuario/acceso', ['id' => $destino->id, 'accesos' => []])->assertForbidden();
        $this->putJson("/api/tipousuario/{$destino->id}", ['nombre' => 'otro'])->assertForbidden();
        $this->deleteJson("/api/tipousuario/{$destino->id}")->assertForbidden();
        $this->assertSame(['subastas'], array_values($destino->fresh()->permisos()));
    }

    public function test_las_marcas_del_sistema_no_se_fijan_por_api(): void
    {
        $this->como($this->con(['tipousuario']));
        $id = $this->postJson('/api/tipousuario', ['nombre' => 'x', 'es_administrador' => true, 'es_registro' => true])->assertOk()->json('id');
        $this->putJson("/api/tipousuario/$id", ['nombre' => 'y', 'es_administrador' => true])->assertOk();
        $tipo = Tipousuario::find($id);
        $this->assertFalse((bool) $tipo->es_administrador);
        $this->assertFalse((bool) $tipo->es_registro);
    }

    public function test_tipos_y_opciones_del_sistema_estan_protegidos(): void
    {
        $this->como($this->admin());
        foreach (Tipousuario::where('es_administrador', true)->orWhere('es_registro', true)->pluck('id') as $id) {
            $this->deleteJson("/api/tipousuario/$id")->assertStatus(422);
        }
        $opcion = $this->opcion('productos');
        $this->deleteJson("/api/opcionmenu/$opcion")->assertStatus(422);
        $this->putJson("/api/opcionmenu/$opcion", ['ruta' => 'otra'])->assertStatus(422);
        $this->postJson('/api/opcionmenu', ['ruta' => 'productos'])->assertStatus(422);
    }

    public function test_dar_y_quitar_un_permiso_por_api_tiene_efecto_inmediato(): void
    {
        $admin = $this->admin();
        $usuario = $this->con();
        $asignar = function (array $ids) use ($admin, $usuario) {
            $this->como($admin)->postJson('/api/tipousuario/acceso', ['id' => $usuario->tipousuario_id, 'accesos' => $ids])->assertOk();
        };
        $intentar = fn () => $this->como($usuario)->deleteJson('/api/categoria/999999999')->status();

        $this->assertSame(403, $intentar());
        $asignar([$this->opcion('categorias')]);
        $this->assertNotSame(403, $intentar());
        $this->como($admin)->getJson("/api/tipousuario/{$usuario->tipousuario_id}/permisos")->assertOk()->assertJsonPath('permisos', ['categorias']);
        $asignar([]);
        $this->assertSame(403, $intentar());
    }

    public function test_login_y_authenticate_devuelven_los_permisos(): void
    {
        $usuario = $this->con(['productos']);
        $login = $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'secreto123'])->assertOk();
        $this->assertSame(['productos'], $login->json('usuario.permisos'));

        $this->como($usuario)->getJson('/api/authenticate')->assertOk()->assertJsonPath('permisos', ['productos']);
    }

    public function test_el_participante_solo_actua_en_su_nombre(): void
    {
        $uno = $this->usuarioDeTipo($this->registro());
        $otro = $this->usuarioDeTipo($this->registro());
        $this->como($uno);

        $this->postJson('/api/bids', ['user_id' => $otro->id, 'bien_id' => 1, 'amount' => 10])->assertForbidden();
        $this->postJson('/api/inscripcion', ['usuario_id' => $otro->id, 'bien_id' => 1])->assertForbidden();
        $this->postJson('/api/bases', ['usuario_id' => $otro->id, 'proceso_id' => 1])->assertForbidden();

        $inscripcion = \App\Models\Inscripcion::firstOrFail();
        $inscripcion->forceFill(['usuario_id' => $uno->id, 'situacion' => 'P'])->save();
        $this->postJson("/api/actualizar-inscripcion/{$inscripcion->id}", ['situacion' => 'A'])->assertForbidden();

        $this->como($otro);
        $this->postJson("/api/actualizar-inscripcion/{$inscripcion->id}", ['comentario' => 'x'])->assertForbidden();
        $this->deleteJson("/api/inscripcion/{$inscripcion->id}")->assertForbidden();
    }
}
