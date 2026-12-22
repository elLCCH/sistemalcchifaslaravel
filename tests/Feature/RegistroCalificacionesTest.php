<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistroCalificacionesController;
use App\Models\Planteldocentes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RegistroCalificacionesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('anios', function (Blueprint $t) { $t->integer('id'); $t->string('Anio'); });
        Schema::create('carreras', function (Blueprint $t) { $t->integer('id'); $t->integer('instituciones_id'); $t->string('CantidadEvaluaciones'); });
        Schema::create('plandeestudios', function (Blueprint $t) {
            $t->integer('id'); $t->integer('carreras_id'); $t->integer('anio_id');
            $t->string('NombreMateria'); $t->string('SiglaMateria'); $t->string('LvlCurso');
        });
        Schema::create('materias', function (Blueprint $t) { $t->integer('id'); $t->integer('plandeestudios_id'); $t->string('Paralelo'); });
        Schema::create('estudiantesifas', function (Blueprint $t) {
            $t->integer('id'); $t->string('Ap_Paterno'); $t->string('Ap_Materno');
            $t->string('Nombre'); $t->string('CI'); $t->string('Foto')->nullable();
        });
        Schema::create('infoestudiantesifas', function (Blueprint $t) {
            $t->integer('id'); $t->integer('estudiantesifas_id'); $t->integer('instituciones_id');
            $t->string('InstrumentoMusical')->nullable(); $t->string('InstrumentoMusicalSecundario')->nullable();
        });
        Schema::create('calificaciones', function (Blueprint $t) {
            $t->integer('id'); $t->integer('materias_id'); $t->integer('infoestudiantesifas_id');
            $t->integer('Teorico1')->nullable(); $t->integer('Practico1')->nullable(); $t->integer('Promedio')->nullable();
        });
        Schema::create('evaluaciones_materia', function (Blueprint $t) {
            $t->increments('id'); $t->integer('materias_id'); $t->integer('numero_eval'); $t->string('nombre')->nullable();
            $t->integer('limite_teorico'); $t->integer('limite_practico'); $t->integer('modo_eval'); $t->integer('habilitada'); $t->timestamps();
        });
        Schema::create('rubros_evaluacion', function (Blueprint $t) {
            $t->increments('id'); $t->integer('evaluacion_id'); $t->string('tipo'); $t->string('clase')->default('NOTA'); $t->string('nombre');
            $t->integer('max_puntos'); $t->integer('orden'); $t->integer('es_asistencia'); $t->integer('habilitado');
            $t->decimal('ponderacion', 6, 2)->nullable(); $t->boolean('fijo_final')->default(false); $t->timestamps();
        });
        Schema::create('notas_rubro', function (Blueprint $t) {
            $t->increments('id'); $t->integer('rubro_id'); $t->integer('infoestudiantesifas_id'); $t->integer('nota')->nullable(); $t->text('valor_texto')->nullable();
            $t->timestamps(); $t->unique(['rubro_id', 'infoestudiantesifas_id']);
        });

        DB::table('anios')->insert(['id' => 1, 'Anio' => '2026']);
        DB::table('carreras')->insert(['id' => 1, 'instituciones_id' => 1, 'CantidadEvaluaciones' => '4 EVALUACIONES']);
        DB::table('plandeestudios')->insert(['id' => 1, 'carreras_id' => 1, 'anio_id' => 1, 'NombreMateria' => 'Música', 'SiglaMateria' => 'M', 'LvlCurso' => 'Primero']);
        DB::table('materias')->insert(['id' => 1, 'plandeestudios_id' => 1, 'Paralelo' => 'A']);
        DB::table('estudiantesifas')->insert(['id' => 1, 'Ap_Paterno' => 'Alumno', 'Ap_Materno' => '', 'Nombre' => 'Uno', 'CI' => '1']);
        DB::table('infoestudiantesifas')->insert(['id' => 1, 'estudiantesifas_id' => 1, 'instituciones_id' => 1]);
        DB::table('calificaciones')->insert(['id' => 1, 'materias_id' => 1, 'infoestudiantesifas_id' => 1, 'Teorico1' => 12, 'Practico1' => 40, 'Promedio' => 52]);
        DB::table('evaluaciones_materia')->insert(['id' => 1, 'materias_id' => 1, 'numero_eval' => 1, 'limite_teorico' => 30, 'limite_practico' => 70, 'modo_eval' => 3, 'habilitada' => 1]);
        DB::table('rubros_evaluacion')->insert([
            ['id' => 1, 'evaluacion_id' => 1, 'tipo' => 'TEO', 'nombre' => 'Tarea', 'max_puntos' => 20, 'orden' => 1, 'es_asistencia' => 0, 'habilitado' => 1, 'fijo_final' => 0],
            ['id' => 2, 'evaluacion_id' => 1, 'tipo' => 'TEO', 'nombre' => 'Asistencia', 'max_puntos' => 10, 'orden' => 9999, 'es_asistencia' => 1, 'habilitado' => 1, 'fijo_final' => 1],
        ]);
    }

    private function request(string $method, array $data = []): Request
    {
        $request = Request::create('/', $method, $data);
        $docente = new Planteldocentes();
        $docente->instituciones_id = 1;
        $request->setUserResolver(fn () => $docente);
        return $request;
    }

    private function guardar(array $items)
    {
        return (new RegistroCalificacionesController())->bulkSave($this->request('POST', [
            'materias_id' => 1, 'numero_eval' => 1, 'avg_eval_count' => '4 EVALUACIONES', 'items' => $items,
        ]));
    }

    public function test_guarda_y_recarga_notas_sin_modificar_calificaciones(): void
    {
        $calificacion = (array) DB::table('calificaciones')->first();
        $item = ['infoestudiantesifas_id' => 1, 'rubro_id' => 1, 'nota' => 15];
        $this->assertSame(200, $this->guardar([$item])->getStatusCode());
        $item['nota'] = 7;
        $this->assertSame(200, $this->guardar([$item])->getStatusCode());
        $this->assertSame($calificacion, (array) DB::table('calificaciones')->first());
        $this->assertSame(7, DB::table('notas_rubro')->value('nota'));
        $response = (new RegistroCalificacionesController())->index($this->request('GET'), 1)->getData(true);
        $this->assertSame(7, $response['notas'][0]['nota']);
        $this->assertArrayNotHasKey('Teorico1', $response['data'][0]);
        $item['nota'] = null;
        $this->assertSame(200, $this->guardar([$item])->getStatusCode());
        $this->assertNull(DB::table('notas_rubro')->value('nota'));
        $this->assertSame($calificacion, (array) DB::table('calificaciones')->first());
    }

    public function test_rechaza_lote_con_rubro_invalido_o_nota_excesiva_sin_guardar_parcialmente(): void
    {
        $valida = ['infoestudiantesifas_id' => 1, 'rubro_id' => 1, 'nota' => 15];
        foreach ([
            ['infoestudiantesifas_id' => 1, 'rubro_id' => 999, 'nota' => 1],
            ['infoestudiantesifas_id' => 1, 'rubro_id' => 2, 'nota' => 11],
        ] as $invalida) {
            $this->assertSame(422, $this->guardar([$valida, $invalida])->getStatusCode());
            $this->assertSame(0, DB::table('notas_rubro')->count());
        }
    }

    public function test_reordena_rubros_por_tipo_y_conserva_asistencia_al_final(): void
    {
        DB::table('rubros_evaluacion')->insert([
            ['id' => 3, 'evaluacion_id' => 1, 'tipo' => 'TEO', 'nombre' => 'Examen', 'max_puntos' => 20, 'orden' => 2, 'es_asistencia' => 0, 'habilitado' => 1],
            ['id' => 4, 'evaluacion_id' => 1, 'tipo' => 'PRA', 'nombre' => 'Práctica', 'max_puntos' => 20, 'orden' => 1, 'es_asistencia' => 0, 'habilitado' => 1],
        ]);
        $controller = new RegistroCalificacionesController();
        $reordenar = fn ($ids) => $controller->reordenarRubros($this->request('PUT', [
            'materias_id' => 1, 'numero_eval' => 1, 'tipo' => 'TEO', 'rubros' => $ids,
        ]));
        $this->assertSame(200, $reordenar([3, 1, 2])->getStatusCode());
        $response = $controller->index($this->request('GET'), 1)->getData(true);
        $this->assertSame([3, 1, 2, 4], array_column($response['rubros'], 'id'));
        foreach ([[1], [1, 4], [1, 3, 4]] as $invalido) {
            $this->assertSame(409, $reordenar($invalido)->getStatusCode());
            $this->assertSame([3, 1, 2, 4], array_column($controller->index($this->request('GET'), 1)->getData(true)['rubros'], 'id'));
        }
        $this->assertSame(422, $reordenar([2, 3, 1])->getStatusCode());
        $this->assertSame(200, $controller->updateRubro($this->request('PUT', [
            'tipo' => 'TEO', 'nombre' => 'Asistencia', 'max_puntos' => 10, 'orden' => 1, 'fijo_final' => false,
        ]), 2)->getStatusCode());
        $this->assertSame(200, $reordenar([2, 3, 1])->getStatusCode());
        $this->assertSame([2, 3, 1, 4], array_column($controller->index($this->request('GET'), 1)->getData(true)['rubros'], 'id'));
    }

    public function test_inicializa_ponderaciones_y_preserva_asistencia_eliminada_en_modo_manual(): void
    {
        DB::table('rubros_evaluacion')->insert([
            ['id' => 3, 'evaluacion_id' => 1, 'tipo' => 'PRA', 'nombre' => 'Práctica 1', 'max_puntos' => 20, 'orden' => 1, 'es_asistencia' => 0, 'habilitado' => 1],
            ['id' => 4, 'evaluacion_id' => 1, 'tipo' => 'PRA', 'nombre' => 'Práctica 2', 'max_puntos' => 20, 'orden' => 2, 'es_asistencia' => 0, 'habilitado' => 1],
            ['id' => 5, 'evaluacion_id' => 1, 'tipo' => 'PRA', 'nombre' => 'Práctica 3', 'max_puntos' => 20, 'orden' => 3, 'es_asistencia' => 0, 'habilitado' => 1],
        ]);
        $controller = new RegistroCalificacionesController();
        $modo = fn ($valor) => $controller->updateEvaluacion($this->request('PUT', ['materias_id' => 1, 'numero_eval' => 1, 'modo_eval' => $valor]));
        $this->assertSame(200, $modo(4)->getStatusCode());
        $rubros = DB::table('rubros_evaluacion')->orderBy('id')->get()->keyBy('id');
        $this->assertEquals([20, 10, 23.34, 23.33, 23.33], $rubros->pluck('ponderacion')->all());
        $this->assertSame(100, (int) $rubros[3]->max_puntos);
        $this->assertSame(10, (int) $rubros[2]->max_puntos);

        $this->assertSame(200, $controller->updateRubro($this->request('PUT', [
            'tipo' => 'TEO', 'nombre' => 'Asistencia', 'max_puntos' => 10, 'orden' => 1,
            'ponderacion' => 7, 'fijo_final' => false,
        ]), 2)->getStatusCode());
        $this->assertSame(200, $controller->deleteRubro($this->request('DELETE'), 2)->getStatusCode());
        $controller->index($this->request('GET'), 1);
        $this->assertSame(0, (int) DB::table('rubros_evaluacion')->where('id', 2)->value('habilitado'));
        $this->assertSame(200, $modo(5)->getStatusCode());
        $this->assertSame(70, (int) DB::table('rubros_evaluacion')->where('id', 3)->value('max_puntos'));
        $this->assertEquals(23.34, DB::table('rubros_evaluacion')->where('id', 3)->value('ponderacion'));
        $this->assertSame(200, $modo(3)->getStatusCode());
        $this->assertSame(1, (int) DB::table('rubros_evaluacion')->where('id', 2)->value('habilitado'));
    }

    public function test_guarda_ponderacion_y_fijacion_de_un_nuevo_rubro_manual(): void
    {
        $controller = new RegistroCalificacionesController();
        $controller->updateEvaluacion($this->request('PUT', ['materias_id' => 1, 'numero_eval' => 1, 'modo_eval' => 4]));
        $datos = ['materias_id' => 1, 'numero_eval' => 1, 'tipo' => 'PRA', 'nombre' => 'Trabajo', 'max_puntos' => 100, 'orden' => 600, 'fijo_final' => true];
        $this->assertSame(422, $controller->storeRubro($this->request('POST', $datos))->getStatusCode());
        $datos['ponderacion'] = 60.25;
        $resultado = $controller->storeRubro($this->request('POST', $datos));
        $this->assertSame(201, $resultado->getStatusCode());
        $rubro = $resultado->getData(true)['rubro'];
        $this->assertEquals(60.25, $rubro['ponderacion']);
        $this->assertSame(1, (int) $rubro['fijo_final']);
        $this->assertSame(100, (int) $rubro['max_puntos']);
        $this->assertSame(200, $this->guardar([['infoestudiantesifas_id' => 1, 'rubro_id' => $rubro['id'], 'nota' => 50]])->getStatusCode());
        $recargado = $controller->index($this->request('GET'), 1)->getData(true);
        $this->assertEquals(60.25, collect($recargado['rubros'])->firstWhere('id', $rubro['id'])['ponderacion']);
        $this->assertSame(50, $recargado['notas'][0]['nota']);
    }

    public function test_columna_informativa_se_guarda_y_recarga_sin_participar_en_ponderaciones(): void
    {
        $controller = new RegistroCalificacionesController();
        $crear = fn ($eval) => $controller->storeRubro($this->request('POST', [
            'materias_id' => 1, 'numero_eval' => $eval, 'tipo' => 'PRA', 'clase' => 'TEXTO',
            'nombre' => 'Observaciones', 'max_puntos' => 1, 'orden' => 600, 'fijo_final' => true,
        ]))->getData(true)['rubro'];

        $controller->updateEvaluacion($this->request('PUT', ['materias_id' => 1, 'numero_eval' => 1, 'modo_eval' => 4]));
        $columna = $crear(1);
        $otra = $crear(2);
        $this->assertSame('TEXTO', $columna['clase']);
        $this->assertNull($columna['ponderacion']);
        $this->assertSame(1, (int) $columna['fijo_final']);

        $nota = ['infoestudiantesifas_id' => 1, 'rubro_id' => 1, 'nota' => 15];
        $texto = ['infoestudiantesifas_id' => 1, 'rubro_id' => $columna['id'], 'valor_texto' => '0012'];
        $this->assertSame(200, $this->guardar([$nota, $texto])->getStatusCode());
        $resultado = $controller->index($this->request('GET'), 1)->getData(true);
        $this->assertSame('0012', collect($resultado['notas'])->firstWhere('rubro_id', $columna['id'])['valor_texto']);
        $this->assertSame(422, $this->guardar([['infoestudiantesifas_id' => 1, 'rubro_id' => $otra['id'], 'valor_texto' => 'Otra evaluación']])->getStatusCode());

        foreach ([5, 3, 1, 2, 4] as $modo) {
            $this->assertSame(200, $controller->updateEvaluacion($this->request('PUT', [
                'materias_id' => 1, 'numero_eval' => 1, 'modo_eval' => $modo,
            ]))->getStatusCode());
            $guardada = DB::table('rubros_evaluacion')->where('id', $columna['id'])->first();
            $this->assertNull($guardada->ponderacion);
            $this->assertSame(1, (int) $guardada->max_puntos);
        }

        $texto['valor_texto'] = 'Texto libre';
        $this->assertSame(200, $this->guardar([$texto])->getStatusCode());
        $this->assertSame('Texto libre', DB::table('notas_rubro')->where('rubro_id', $columna['id'])->value('valor_texto'));
        $texto['valor_texto'] = null;
        $this->assertSame(200, $this->guardar([$texto])->getStatusCode());
        $this->assertNull(DB::table('notas_rubro')->where('rubro_id', $columna['id'])->value('valor_texto'));
    }

    public function test_rechaza_valores_de_clase_incorrecta_sin_guardar_el_lote(): void
    {
        DB::table('rubros_evaluacion')->insert([
            'id' => 3, 'evaluacion_id' => 1, 'tipo' => 'TEO', 'clase' => 'TEXTO', 'nombre' => 'Texto',
            'max_puntos' => 1, 'orden' => 2, 'es_asistencia' => 0, 'habilitado' => 1,
        ]);
        $valida = ['infoestudiantesifas_id' => 1, 'rubro_id' => 1, 'nota' => 10];
        foreach ([
            ['infoestudiantesifas_id' => 1, 'rubro_id' => 3, 'nota' => 1],
            ['infoestudiantesifas_id' => 1, 'rubro_id' => 1, 'valor_texto' => '10'],
            ['infoestudiantesifas_id' => 1, 'rubro_id' => 3, 'nota' => null, 'valor_texto' => 'dato'],
            ['infoestudiantesifas_id' => 1, 'rubro_id' => 3],
        ] as $invalida) {
            $this->assertSame(422, $this->guardar([$valida, $invalida])->getStatusCode());
            $this->assertSame(0, DB::table('notas_rubro')->count());
        }
    }

    public function test_el_guardado_conserva_los_espacios_del_texto_en_el_middleware(): void
    {
        app(\Illuminate\Contracts\Http\Kernel::class);
        DB::table('rubros_evaluacion')->insert([
            'id' => 3, 'evaluacion_id' => 1, 'tipo' => 'TEO', 'clase' => 'TEXTO', 'nombre' => 'Texto',
            'max_puntos' => 1, 'orden' => 2, 'es_asistencia' => 0, 'habilitado' => 1,
        ]);
        $request = Request::create('/api/registrocalificaciones/bulk-save', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['materias_id' => 1, 'numero_eval' => 1, 'items' => [[
            'infoestudiantesifas_id' => 1, 'rubro_id' => 3, 'valor_texto' => '  dato  ',
        ]]]));
        $middleware = new \Illuminate\Foundation\Http\Middleware\TrimStrings();
        $middleware->handle($request, fn ($request) => $request);
        $this->assertSame('  dato  ', $request->input('items.0.valor_texto'));
        $docente = new Planteldocentes();
        $docente->instituciones_id = 1;
        $request->setUserResolver(fn () => $docente);
        $this->assertSame(200, (new RegistroCalificacionesController())->bulkSave($request)->getStatusCode());
        $this->assertSame('  dato  ', DB::table('notas_rubro')->where('rubro_id', 3)->value('valor_texto'));
    }

    public function test_limita_el_texto_a_5000_caracteres_sin_sobrescribir(): void
    {
        DB::table('rubros_evaluacion')->insert([
            'id' => 3, 'evaluacion_id' => 1, 'tipo' => 'TEO', 'clase' => 'TEXTO', 'nombre' => 'Texto',
            'max_puntos' => 1, 'orden' => 2, 'es_asistencia' => 0, 'habilitado' => 1,
        ]);
        $item = ['infoestudiantesifas_id' => 1, 'rubro_id' => 3, 'valor_texto' => str_repeat('a', 5000)];
        $this->assertSame(200, $this->guardar([$item])->getStatusCode());
        $item['valor_texto'] = str_repeat('b', 5001);
        try {
            $this->guardar([$item]);
            $this->fail('Se esperaba un error de validación.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('items.0.valor_texto', $exception->errors());
        }
        $this->assertSame(str_repeat('a', 5000), DB::table('notas_rubro')->where('rubro_id', 3)->value('valor_texto'));
    }

    public function test_obtiene_datos_anuales_de_la_pagina_sin_crear_evaluaciones_ni_leer_notas_oficiales(): void
    {
        DB::table('carreras')->where('id', 1)->update(['CantidadEvaluaciones' => '3 EVALUACIONES']);
        DB::table('evaluaciones_materia')->insert([
            ['id' => 2, 'materias_id' => 1, 'numero_eval' => 2, 'limite_teorico' => 30, 'limite_practico' => 70, 'modo_eval' => 4, 'habilitada' => 1],
            ['id' => 4, 'materias_id' => 1, 'numero_eval' => 4, 'limite_teorico' => 30, 'limite_practico' => 70, 'modo_eval' => 3, 'habilitada' => 1],
        ]);
        DB::table('rubros_evaluacion')->insert([
            ['id' => 3, 'evaluacion_id' => 2, 'tipo' => 'PRA', 'clase' => 'NOTA', 'nombre' => 'Práctica', 'max_puntos' => 100, 'orden' => 1, 'es_asistencia' => 0, 'habilitado' => 1],
            ['id' => 4, 'evaluacion_id' => 2, 'tipo' => 'PRA', 'clase' => 'TEXTO', 'nombre' => 'Texto', 'max_puntos' => 1, 'orden' => 2, 'es_asistencia' => 0, 'habilitado' => 1],
        ]);
        DB::table('notas_rubro')->insert([
            ['rubro_id' => 3, 'infoestudiantesifas_id' => 1, 'nota' => 60],
            ['rubro_id' => 3, 'infoestudiantesifas_id' => 999, 'nota' => 90],
            ['rubro_id' => 4, 'infoestudiantesifas_id' => 1, 'valor_texto' => '123'],
        ]);
        $antes = (array) DB::table('calificaciones')->first();
        $response = (new RegistroCalificacionesController())->index($this->request('GET', ['anuales' => 1]), 1)->getData(true);
        $this->assertCount(1, $response['otras_evaluaciones']);
        $grupo = $response['otras_evaluaciones'][0];
        $this->assertSame(2, $grupo['evaluacion']['numero_eval']);
        $this->assertSame([3], array_column($grupo['rubros'], 'id'));
        $this->assertSame([60], array_column($grupo['notas'], 'nota'));
        $this->assertSame([1], array_column($grupo['notas'], 'infoestudiantesifas_id'));
        $this->assertArrayNotHasKey('valor_texto', $grupo['notas'][0]);
        $this->assertSame(3, DB::table('evaluaciones_materia')->count());
        $this->assertSame($antes, (array) DB::table('calificaciones')->first());
        $normal = (new RegistroCalificacionesController())->index($this->request('GET'), 1)->getData(true);
        $this->assertArrayNotHasKey('otras_evaluaciones', $normal);
    }
}
