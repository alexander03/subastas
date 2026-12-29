<?php

namespace Tests\Feature;

use App\Models\Bid;
use App\Models\Bien;
use App\Models\Etapa;
use App\Models\Inscripcion;
use App\Models\Proceso;
use App\Models\Producto;
use App\Models\ResetCodePassword;
use App\Models\Tipousuario;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Corre contra db_subastas_test (copia ya migrada). Cada test se revierte.
 */
class SubastaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.mysql.database');
        if (!Str::endsWith($base, '_test')) {
            $this->fail("Los tests no pueden correr contra la base '$base'.");
        }
        // Las pruebas de correo lo arman de verdad, con el transporte en memoria
        if (!in_array($this->getName(), ['test_aprobar_avisa_al_participante', 'test_contacto_envia_correo_si_hay_destino'], true)) {
            Mail::fake();
        }
    }

    private function asuntos(): array
    {
        return app('mail.manager')->mailer()->getSwiftMailer()->getTransport()->messages()->map->getSubject()->all();
    }

    private function usuario(bool $admin = false): User
    {
        $usuario = User::first()->replicate();
        $usuario->email = Str::random(12) . '@test.invalid';
        $usuario->password = 'secreto123';
        $usuario->tipousuario_id = Tipousuario::where($admin ? 'es_administrador' : 'es_registro', true)->value('id');
        $usuario->save();

        return $usuario;
    }

    private function como(User $usuario): self
    {
        Sanctum::actingAs($usuario->fresh());

        return $this;
    }

    private function datosProceso(array $proceso = []): array
    {
        return [
            'process' => $proceso + [
                'nombre' => 'Proceso test', 'descripcion' => 'x', 'fechainicio' => now()->toDateTimeString(),
                'fechafin' => now()->addDay()->toDateTimeString(), 'tipo' => 'Publica', 'situacion' => 'P',
                'modalidad' => 'Electrónica', 'tiempo' => 2, 'bases' => 'N',
                'empresa_id' => \App\Models\Empresa::value('id'),
            ],
            'products' => [['id' => Producto::value('id'), 'garantia' => 10]],
            'stages' => [['tipo' => '3', 'fechainicio' => now()->toDateTimeString(), 'fechafin' => now()->addDay()->toDateTimeString(), 'situacion' => 'P']],
        ];
    }

    public function test_el_front_puede_enviar_el_tipo_de_etapa_como_numero()
    {
        $datos = $this->datosProceso();
        $base = $datos['stages'][0];
        $datos['stages'] = [['tipo' => 1] + $base, ['tipo' => 2] + $base, ['tipo' => '3'] + $base, ['tipo' => 4] + $base];
        $this->como($this->usuario(true));

        $id = $this->postJson('/api/proceso/store2', ['data' => json_encode($datos)])->assertOk()->json('id');
        $this->postJson('/api/proceso/update2', ['id' => $id, 'data' => json_encode($datos)])->assertOk();
        $this->assertSame(4, Etapa::where('proceso_id', $id)->count());

        $datos['stages'][1]['tipo'] = '1';
        $this->postJson('/api/proceso/update2', ['id' => $id, 'data' => json_encode($datos)])->assertStatus(422);
    }

    private function registrar(array $datos)
    {
        return $this->como($this->usuario(true))->postJson('/api/proceso/store2', ['data' => json_encode($datos)]);
    }

    private function bien(string $modalidad = 'Electrónica'): Bien
    {
        $id = $this->registrar($this->datosProceso(['modalidad' => $modalidad, 'preciobase' => 50]))->assertOk()->json('id');

        return Bien::where('proceso_id', $id)->firstOrFail();
    }

    private function iniciado(string $modalidad = 'Electrónica'): Bien
    {
        $bien = $this->bien($modalidad);
        $ruta = $modalidad === 'Electrónica' ? 'empezarSubasta' : 'empezarSubastaManual';
        $this->como($this->usuario(true))->postJson("/api/bien/$ruta", ['bien_id' => $bien->id])->assertOk();

        return $bien->fresh();
    }

    private function postor(Bien $bien, string $situacion = 'A'): User
    {
        $usuario = $this->usuario();
        Inscripcion::create(['fecha' => now(), 'situacion' => $situacion, 'facturacion' => '', 'bien_id' => $bien->id, 'usuario_id' => $usuario->id, 'etapa_id' => Etapa::where('proceso_id', $bien->proceso_id)->value('id')]);

        return $usuario;
    }

    private function pujar(User $usuario, Bien $bien, $monto)
    {
        return $this->como($usuario)->postJson('/api/bids', ['user_id' => $usuario->id, 'bien_id' => $bien->id, 'amount' => $monto]);
    }

    public function test_gana_la_puja_mas_alta_y_no_se_aceptan_montos_menores(): void
    {
        $bien = $this->iniciado();
        $uno = $this->postor($bien);
        $dos = $this->postor($bien);

        $this->pujar($uno, $bien, 900)->assertOk();
        foreach ([1, 900, 0, -5, 'abc'] as $monto) {
            $this->pujar($dos, $bien, $monto)->assertStatus(422);
        }
        $this->pujar($dos, $bien, 901)->assertOk();
        $this->assertEquals(901, $bien->fresh()->bid->amount);
    }

    public function test_solo_puja_un_inscrito_aprobado(): void
    {
        $bien = $this->iniciado();
        $this->pujar($this->usuario(), $bien, 100)->assertForbidden();
        $this->pujar($this->postor($bien, 'R'), $bien, 100)->assertForbidden();
        $this->pujar($this->postor($bien, 'P'), $bien, 100)->assertForbidden();
        $this->pujar($this->postor($bien), $bien, 100)->assertOk();
    }

    public function test_no_se_puja_fuera_de_la_subasta(): void
    {
        $bien = $this->bien();
        $postor = $this->postor($bien);
        $this->pujar($postor, $bien, 100)->assertStatus(422);
        $bien->update(['situacion' => 'F']);
        $this->pujar($postor, $bien, 100)->assertStatus(422);
        $this->como($postor)->postJson('/api/bids', ['user_id' => $postor->id, 'bien_id' => 999999999, 'amount' => 1])->assertNotFound();
    }

    public function test_las_pujas_no_exponen_datos_personales(): void
    {
        $bien = $this->iniciado();
        $postor = $this->postor($bien);
        $respuesta = $this->pujar($postor, $bien, 100)->assertOk();
        $lista = $this->getJson("/api/bids?bien_id={$bien->id}")->assertOk();
        foreach ([$respuesta->json('user'), $lista->json('0.user')] as $usuario) {
            $this->assertEqualsCanonicalizing(Bid::DATOS_PUBLICOS_USUARIO, array_keys($usuario));
        }
    }

    public function test_el_contador_cierra_la_subasta(): void
    {
        foreach (['Electrónica' => 'proceso:contador', 'Viva Voz' => 'proceso:contadormanual'] as $modalidad => $comando) {
            $bien = $this->iniciado($modalidad);
            $this->pujar($this->postor($bien), $bien, 100)->assertOk();
            if ($modalidad === 'Viva Voz') {
                $this->como($this->usuario(true))->postJson('/api/bien/contadorSubastaManual', ['bien_id' => $bien->id])->assertOk();
            }
            // La electrónica cierra a su hora de fin; la viva voz, con su conteo
            if ($modalidad === 'Electrónica') {
                $this->travel(2)->days();
            }
            for ($i = 0; $i < 3; $i++) {
                $this->artisan($comando)->assertExitCode(0);
            }
            $this->assertSame('F', $bien->fresh()->situacion, $modalidad);
        }
    }

    public function test_un_bien_en_subasta_o_finalizado_no_se_altera(): void
    {
        $bien = $this->iniciado();
        $datos = $this->datosProceso();
        foreach (['E', 'F'] as $situacion) {
            $bien->update(['situacion' => $situacion]);
            $this->como($this->usuario(true));
            $this->putJson("/api/bien/{$bien->id}", ['situacion' => 'P'])->assertStatus(422);
            $this->putJson("/api/bien/{$bien->id}", ['garantia' => 1])->assertStatus(422);
            $this->deleteJson("/api/bien/{$bien->id}")->assertStatus(422);
            $this->postJson('/api/bien/empezarSubasta', ['bien_id' => $bien->id])->assertStatus(422);
        }
        $bien->update(['situacion' => 'E']);
        $rapido = $this->datosProceso(['tiempo' => 99]);
        $this->postJson('/api/proceso/update2', ['id' => $bien->proceso_id, 'data' => json_encode($rapido)])->assertStatus(422);
        $this->deleteJson("/api/proceso/{$bien->proceso_id}")->assertStatus(422);

        // Finalizado: no se puede quitar del proceso
        $bien->update(['situacion' => 'F']);
        $datos['products'] = [['id' => Producto::where('id', '!=', $bien->producto_id)->value('id'), 'garantia' => 1]];
        $this->postJson('/api/proceso/update2', ['id' => $bien->proceso_id, 'data' => json_encode($datos)])->assertStatus(422);
    }

    public function test_el_estado_de_la_subasta_no_se_cambia_a_mano(): void
    {
        $bien = $this->bien();
        $this->como($this->usuario(true))->putJson("/api/bien/{$bien->id}", ['situacion' => 'F'])->assertStatus(422);
        $this->putJson("/api/bien/{$bien->id}", ['garantia' => 25])->assertOk();
    }

    public function test_un_registro_incompleto_no_deja_datos_a_medias(): void
    {
        $casos = [];
        foreach (['process.nombre', 'process.fechainicio', 'process.empresa_id', 'process.tiempo', 'products.0.garantia', 'stages.0.fechafin'] as $campo) {
            $datos = $this->datosProceso();
            data_set($datos, $campo, null);
            $casos[$campo] = $datos;
        }
        $casos['sin bienes'] = ['products' => []] + $this->datosProceso();
        $casos['fin antes del inicio'] = $this->datosProceso(['fechafin' => now()->subYear()->toDateTimeString()]);

        $antes = Proceso::count();
        foreach ($casos as $nombre => $datos) {
            $this->assertSame(422, $this->registrar($datos)->status(), $nombre);
        }
        $this->assertSame($antes, Proceso::count());
    }

    public function test_editar_crea_la_etapa_nueva_y_borrar_arrastra_bienes(): void
    {
        $bien = $this->bien();
        $datos = $this->datosProceso(['nombre' => 'Editado']);
        $datos['stages'][] = ['tipo' => '2'] + $datos['stages'][0];
        $this->como($this->usuario(true))->postJson('/api/proceso/update2', ['id' => $bien->proceso_id, 'data' => json_encode($datos)])->assertOk();
        $this->assertSame(2, Etapa::where('proceso_id', $bien->proceso_id)->count());

        $this->deleteJson("/api/proceso/{$bien->proceso_id}")->assertOk();
        $this->assertNull(Bien::find($bien->id));
        $this->assertSame(0, Etapa::where('proceso_id', $bien->proceso_id)->count());
    }

    public function test_se_puede_editar_en_subasta_sin_cambiar_sus_reglas(): void
    {
        $bien = $this->iniciado();
        $this->como($this->usuario(true));
        $editar = function (array $proceso, array $extra = []) use ($bien) {
            $datos = $extra + $this->datosProceso($proceso + ['preciobase' => 50]);

            return $this->postJson('/api/proceso/update2', ['id' => $bien->proceso_id, 'data' => json_encode($datos)]);
        };

        $editar(['nombre' => 'Editado'], ['products' => [['id' => $bien->producto_id, 'garantia' => 99]]])->assertOk();
        $this->assertSame('Editado', Proceso::find($bien->proceso_id)->nombre);
        $this->assertSame('E', $bien->fresh()->situacion);
        $this->assertEquals(10, $bien->fresh()->garantia);

        foreach (['modalidad' => 'Viva Voz', 'tiempo' => 30, 'preciobase' => 1] as $campo => $valor) {
            $editar([$campo => $valor])->assertStatus(422);
        }
        $otro = Producto::where('id', '!=', $bien->producto_id)->value('id') ?? tap(Producto::find($bien->producto_id)->replicate())->save()->id;
        $editar([], ['products' => [['id' => $otro, 'garantia' => 10]]])->assertStatus(422);
        $this->assertNotNull(Bien::find($bien->id));
    }

    public function test_una_puja_al_final_no_alarga_la_subasta(): void
    {
        $bien = $this->bien();
        Proceso::find($bien->proceso_id)->update(['tiempo' => 120]);
        Etapa::where('proceso_id', $bien->proceso_id)->where('tipo', '3')->update(['fechafin' => now()->addSeconds(30)]);
        $this->como($this->usuario(true))->postJson('/api/bien/empezarSubasta', ['bien_id' => $bien->id])->assertOk();
        $postor = $this->postor($bien);

        $this->pujar($postor, $bien, 100)->assertOk();
        $this->assertLessThanOrEqual(30, $bien->fresh()->segundoactual);


        $this->travel(31)->seconds();
        $this->pujar($postor, $bien, 200)->assertStatus(422);
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('F', $bien->fresh()->situacion);
        $this->assertEquals(100, $bien->fresh()->bid->amount);
    }

    public function test_aplazar_solo_sin_pujas(): void
    {
        $bien = $this->iniciado();
        $fechas = ['bien_id' => $bien->id, 'fechainicio' => now()->addHour()->toDateTimeString(), 'fechafin' => now()->addHours(2)->toDateTimeString()];
        $this->como($this->usuario(true));

        $this->postJson('/api/bien/aplazarSubasta', ['fechainicio' => now()->subHour()->toDateTimeString()] + $fechas)->assertStatus(422);
        $this->postJson('/api/bien/aplazarSubasta', $fechas)->assertOk()->assertJsonPath('situacion', 'P');
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('P', $bien->fresh()->situacion);

        // A la nueva hora empieza sola, y con una puja ya no se puede aplazar
        $this->travel(61)->minutes();
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('E', $bien->fresh()->situacion);
        $this->pujar($this->postor($bien), $bien, 100)->assertOk();
        $this->como($this->usuario(true))->postJson('/api/bien/aplazarSubasta', [
            'bien_id' => $bien->id, 'fechainicio' => now()->addHour()->toDateTimeString(), 'fechafin' => now()->addHours(2)->toDateTimeString(),
        ])->assertStatus(422);
        $this->assertSame('E', $bien->fresh()->situacion);

        $this->como($this->usuario())->postJson('/api/bien/aplazarSubasta', $fechas)->assertForbidden();
    }

    public function test_aplazar_anulando_las_pujas(): void
    {
        $bien = $this->iniciado();
        $this->pujar($this->postor($bien), $bien, 500)->assertOk();
        $this->como($this->usuario(true));
        $fechas = ['bien_id' => $bien->id, 'fechainicio' => now()->addHour()->toDateTimeString(), 'fechafin' => now()->addHours(2)->toDateTimeString()];

        // Editar el proceso no sirve para mover la hora de una subasta con pujas
        $datos = $this->datosProceso(['preciobase' => 50]);
        $datos['stages'][0]['fechafin'] = now()->addDays(3)->toDateTimeString();
        $this->postJson('/api/proceso/update2', ['id' => $bien->proceso_id, 'data' => json_encode($datos)])->assertStatus(422);

        $this->postJson('/api/bien/aplazarSubasta', $fechas)->assertStatus(422);
        $this->postJson('/api/bien/aplazarSubasta', ['anular_pujas' => true] + $fechas)->assertOk()->assertJsonPath('situacion', 'P');
        $this->assertNull($bien->fresh()->bid_id);
        $this->assertSame(0, Bid::where('bien_id', $bien->id)->count());
        $this->assertSame(1, Bid::onlyTrashed()->where('bien_id', $bien->id)->count());

        // Al volver a empezar, la puja anulada no fija el monto mínimo
        $this->travel(61)->minutes();
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->pujar($this->postor($bien), $bien, 100)->assertOk();
    }

    public function test_aplazar_reabre_una_finalizada(): void
    {
        $bien = $this->iniciado();
        $this->pujar($this->postor($bien), $bien, 500)->assertOk();
        $this->como($this->usuario(true))->postJson('/api/bien/finalizarSubastaManual', ['bien_id' => $bien->id])->assertOk();
        $fechas = ['bien_id' => $bien->id, 'fechainicio' => now()->addHour()->toDateTimeString(), 'fechafin' => now()->addHours(2)->toDateTimeString()];

        // Tenía ganador: solo se reabre si se pide anular las pujas
        $this->postJson('/api/bien/aplazarSubasta', $fechas)->assertStatus(422);
        $this->assertSame('F', $bien->fresh()->situacion);
        $this->postJson('/api/bien/aplazarSubasta', ['anular_pujas' => true] + $fechas)->assertOk()->assertJsonPath('situacion', 'P');
        $this->assertNull($bien->fresh()->fechafin);
        $this->assertNull($bien->fresh()->bid_id);

        $this->travel(61)->minutes();
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('E', $bien->fresh()->situacion);
    }

    public function test_tras_una_puja_cuenta_el_tiempo_del_proceso_y_cierra(): void
    {
        $bien = $this->iniciado();
        Proceso::find($bien->proceso_id)->update(['tiempo' => 120]);
        $this->pujar($this->postor($bien), $bien, 100)->assertOk();
        $this->assertEquals(120, $bien->fresh()->segundoactual);

        // Sin otra puja, al acabarse finaliza aunque falte mucho para la hora de fin
        $bien->fresh()->update(['segundoactual' => 1]);
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('F', $bien->fresh()->situacion);
    }

    public function test_no_se_listan_inscripciones_de_procesos_eliminados(): void
    {
        $borrado = $this->bien();
        $antiguo = $this->bien();
        $vigente = $this->bien();
        $usuario = $this->postor($borrado);
        foreach ([$antiguo, $vigente] as $bien) {
            Inscripcion::where('usuario_id', $usuario->id)->first()->replicate()->fill(['bien_id' => $bien->id])->save();
        }

        $this->como($this->usuario(true))->deleteJson("/api/proceso/{$borrado->proceso_id}")->assertOk();
        $this->assertSame(0, Inscripcion::where('bien_id', $borrado->id)->count());
        // Borrado antes de este cambio: la inscripción sigue en la base, pero no sale
        $antiguo->proceso->delete();

        $this->como($usuario);
        foreach (['inscripcionesByUser' => null, 'inscripcion' => 'data'] as $uri => $clave) {
            $lista = $this->getJson("/api/$uri")->assertOk()->json();
            $this->assertSame([$vigente->id], array_column($lista['data'] ?? $lista, 'bien_id'), $uri);
        }
    }

    public function test_los_pdf_salen_con_bienes_sin_pujas_y_bienes_quitados(): void
    {
        $sinPujas = $this->iniciado();
        $this->postor($sinPujas);
        $sinPujas->update(['situacion' => 'F']);
        $quitado = $this->bien();
        $quitado->delete();

        $this->como($this->usuario(true));
        foreach (['procesosListaPDF', 'procesosListaBienesPDF', 'procesosListaParticipantesPDF', 'procesosListaGanadoresPDF'] as $uri) {
            $this->get("/api/$uri")->assertOk();
        }
    }

    public function test_no_se_repite_la_inscripcion(): void
    {
        $bien = $this->bien();
        $postor = $this->postor($bien, 'P');
        $this->como($postor)->postJson('/api/inscripcion', ['usuario_id' => $postor->id, 'bien_id' => $bien->id])
            ->assertStatus(422)->assertJsonPath('message', 'Ya existe una inscripción de este usuario para este bien.');
    }

    public function test_inscribirse_sin_etapa_de_inscripcion_responde_422(): void
    {
        $bien = $this->bien();
        $usuario = $this->usuario();
        $this->como($usuario)->post('/api/inscripcion', [
            'usuario_id' => $usuario->id, 'bien_id' => $bien->id,
            'image' => \Illuminate\Http\UploadedFile::fake()->create('v.pdf', 10, 'application/pdf'),
        ])->assertStatus(422)->assertJsonPath('message', 'El proceso no tiene etapa de inscripción configurada.');
    }

    public function test_un_participante_no_ve_datos_de_otros(): void
    {
        $bien = $this->bien();
        $uno = $this->postor($bien);
        $otro = $this->usuario();
        $inscripcion = Inscripcion::where('usuario_id', $uno->id)->firstOrFail();

        $this->getJson("/api/inscripcionesByUser")->assertStatus(200); // como administrador del registro
        app('auth')->forgetGuards();
        $this->getJson("/api/inscripcionesByUser")->assertUnauthorized();
        $this->getJson("/api/procesosPorUsuario/{$uno->id}")->assertUnauthorized();

        $this->como($otro);
        $this->getJson("/api/inscripcionesByUser?usuario_id={$uno->id}")->assertForbidden();
        $this->assertSame([], $this->getJson('/api/inscripcionesByUser')->assertOk()->json());
        $this->getJson("/api/inscripcion/{$inscripcion->id}")->assertForbidden();
        $this->getJson("/api/procesosPorUsuario/{$uno->id}")->assertForbidden();
        $this->assertSame([], $this->getJson("/api/inscripcion?bien_id={$bien->id}")->assertOk()->json());
        $this->assertSame([], $this->getJson('/api/bases')->assertOk()->json());
    }

    public function test_errores_de_entrada_no_dan_500(): void
    {
        $this->como($this->usuario(true));
        foreach (['categoria', 'tipousuario', 'producto', 'grupomenu', 'opcionmenu', 'acceso', 'proceso', 'bien', 'etapa', 'slider', 'empresa', 'bases', 'contacto'] as $uri) {
            $this->assertSame(422, $this->postJson("/api/$uri", [])->status(), "crear $uri");
        }
        foreach (['categoria', 'tipousuario', 'producto', 'grupomenu', 'opcionmenu', 'acceso', 'proceso', 'bien', 'etapa', 'slider', 'empresa', 'bases', 'contacto', 'inscripcion', 'usuario'] as $uri) {
            $this->assertContains($this->getJson("/api/$uri/999999999")->status(), [404], "ver $uri");
            $this->assertSame(404, $this->deleteJson("/api/$uri/999999999")->status(), "borrar $uri");
        }
        $this->postJson('/api/usuario', [])->assertStatus(422);
        $this->post('/api/usuario', [])->assertStatus(422);
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');
        $this->postJson('/api/login', ['email' => 'nadie@test.invalid', 'password' => 'x'])->assertUnauthorized();
    }

    public function test_el_codigo_de_recuperacion_vence_y_se_usa_una_vez(): void
    {
        $usuario = $this->usuario();
        $nueva = ['password' => 'otraclave1', 'password_confirmation' => 'otraclave1'];

        ResetCodePassword::create(['email' => $usuario->email, 'code' => '111111']);
        ResetCodePassword::where('email', $usuario->email)->update(['created_at' => now()->subHours(2)]);
        $this->postJson('/api/password/reset', ['code' => '111111'] + $nueva)->assertStatus(422);

        ResetCodePassword::create(['email' => $usuario->email, 'code' => '222222']);
        $this->postJson('/api/password/reset', ['code' => '222222'] + $nueva)->assertOk();
        $this->postJson('/api/password/reset', ['code' => '222222'] + $nueva)->assertStatus(422);
    }

    public function test_primera_puja_e_incremento_minimo(): void
    {
        $bien = $this->iniciado();
        $postor = $this->postor($bien);
        $this->pujar($postor, $bien, 49)->assertStatus(422);
        $this->pujar($postor, $bien, 50)->assertOk();
        config(['subasta.incremento_minimo' => 10]);
        $this->pujar($postor, $bien, 55)->assertStatus(422);
        $this->pujar($postor, $bien, 60)->assertOk();
    }

    public function test_solo_se_inicia_dentro_de_la_etapa_y_segun_la_modalidad(): void
    {
        $bien = $this->bien();
        $this->como($this->usuario(true));
        $this->postJson('/api/bien/empezarSubastaManual', ['bien_id' => $bien->id])->assertStatus(422);
        $etapa = Etapa::where('proceso_id', $bien->proceso_id)->where('tipo', '3');
        foreach ([[now()->addDay(), now()->addDays(2)], [now()->subDays(2), now()->subDay()]] as [$desde, $hasta]) {
            $etapa->update(['fechainicio' => $desde, 'fechafin' => $hasta]);
            $this->postJson('/api/bien/empezarSubasta', ['bien_id' => $bien->id])->assertStatus(422);
        }
    }

    public function test_electronica_sin_pujas_queda_desierta_al_vencer_la_etapa(): void
    {
        $bien = $this->iniciado();
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('E', $bien->fresh()->situacion);
        $this->travel(2)->days();
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('F', $bien->fresh()->situacion);
        $this->assertNull($bien->fresh()->bid_id);
        $this->assertTrue(Proceso::find($bien->proceso_id)->subasta_finalizada);
    }

    public function test_el_reloj_cierra_la_subasta(): void
    {
        $bien = $this->iniciado();
        $this->pujar($this->postor($bien), $bien, 100)->assertOk();
        $this->travel(2)->days();
        $this->artisan('proceso:reloj', ['--segundos' => 2])->assertExitCode(0);
        $this->assertSame('F', $bien->fresh()->situacion);
    }

    public function test_la_electronica_empieza_sola_a_su_hora(): void
    {
        $bien = $this->bien();
        $viva = $this->bien('Viva Voz');
        $etapa = Etapa::where('proceso_id', $bien->proceso_id)->where('tipo', '3');
        $etapa->update(['fechainicio' => now()->addMinutes(5), 'fechafin' => now()->addMinutes(15)]);

        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('P', $bien->fresh()->situacion);

        $this->travel(6)->minutes();
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('E', $bien->fresh()->situacion);
        $this->assertSame('P', $viva->fresh()->situacion);

        // Sin pujas no corre la cuenta regresiva: dura hasta el fin de la etapa
        for ($i = 0; $i < 5; $i++) {
            $this->artisan('proceso:contador')->assertExitCode(0);
        }
        $this->assertSame('E', $bien->fresh()->situacion);
        $this->travel(10)->minutes();
        $this->artisan('proceso:contador')->assertExitCode(0);
        $this->assertSame('F', $bien->fresh()->situacion);
    }

    public function test_la_sala_se_abre_al_cerrar_las_inscripciones_solo_a_aprobados(): void
    {
        $bien = $this->bien();
        Etapa::where('proceso_id', $bien->proceso_id)->where('tipo', '3')
            ->update(['fechainicio' => now()->addHour(), 'fechafin' => now()->addHours(2)]);
        $inscripcion = Etapa::create(['proceso_id' => $bien->proceso_id, 'tipo' => '2', 'situacion' => 'P', 'fechainicio' => now()->subDay(), 'fechafin' => now()->addMinutes(10)]);
        $aprobado = $this->postor($bien);
        $pendiente = $this->postor($bien, 'P');
        $puede = function (?User $usuario) use ($bien) {
            app('auth')->forgetGuards();
            if ($usuario) {
                $this->como($usuario);
            }
            return $this->getJson("/api/subasta/verificarAcceso?bien_id={$bien->id}")->assertOk()->json('puede_ingresar');
        };

        $this->assertFalse($puede($aprobado), 'inscripciones abiertas');
        $inscripcion->update(['fechafin' => now()->subMinute()]);
        $this->assertTrue($puede($aprobado));
        $this->assertFalse($puede($pendiente));
        $this->assertFalse($puede(null));
        $bien->update(['situacion' => 'E']);
        $this->assertTrue($puede($aprobado), 'en curso');
        $bien->update(['situacion' => 'F']);
        $this->assertFalse($puede($aprobado), 'finalizada');
    }

    public function test_aprobar_avisa_al_participante(): void
    {
        $bien = $this->bien();
        $postor = $this->postor($bien, 'P');
        $inscripcion = Inscripcion::where('usuario_id', $postor->id)->firstOrFail();
        $this->como($this->usuario(true))->postJson("/api/actualizar-inscripcion/{$inscripcion->id}", ['situacion' => 'R'])->assertOk();
        $this->assertSame(['Inscripción rechazada'], $this->asuntos());
    }

    public function test_contacto_envia_correo_si_hay_destino(): void
    {
        config(['subasta.correo_contacto' => 'destino@test.invalid']);
        $datos = array_fill_keys(['nombres', 'apellidos', 'tipodocumento', 'numero', 'correo', 'telefono', 'mensaje'], '1');
        $this->postJson('/api/contacto/guardar', $datos)->assertOk();
        $this->assertSame(['Nuevo mensaje de contacto'], $this->asuntos());
    }

    public function test_el_bien_informa_el_horario_de_su_subasta(): void
    {
        $bien = $this->bien();
        $etapa = Etapa::where('proceso_id', $bien->proceso_id)->where('tipo', '3')->first();

        $r = $this->getJson("/api/bien/{$bien->id}")->assertOk();
        $r->assertJsonPath('fechafinsubasta', $etapa->fechafin)->assertJsonPath('fechainiciosubasta', $etapa->fechainicio);
        $this->assertNull($r->json('fechafin'));
    }
}
