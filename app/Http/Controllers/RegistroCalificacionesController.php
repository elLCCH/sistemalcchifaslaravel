<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Controller;
use App\Http\Middleware\UpdateTokenExpiration;

class RegistroCalificacionesController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum', UpdateTokenExpiration::class]);
    }

    private function ensureMateriaInInstitucion(Request $request, int $materiaId): array
    {
        $user = $request->user();
        if (!$user) {
            abort(404);
        }

        $isSuperAdmin = empty($user->instituciones_id);

        $materia = DB::table('materias')
            ->join('plandeestudios', 'materias.plandeestudios_id', '=', 'plandeestudios.id')
            ->join('carreras', 'plandeestudios.carreras_id', '=', 'carreras.id')
            ->leftJoin('anios', 'plandeestudios.anio_id', '=', 'anios.id')
            ->where('materias.id', $materiaId)
            ->select([
                'materias.id',
                'materias.Paralelo as MateriaParalelo',
                'plandeestudios.NombreMateria',
                'plandeestudios.SiglaMateria',
                'plandeestudios.LvlCurso',
                'anios.Anio',
                'carreras.CantidadEvaluaciones',
                'carreras.instituciones_id as instituciones_id',
            ])
            ->first();

        if (!$materia) {
            abort(404);
        }

        $institucionId = (int) ($materia->instituciones_id ?? 0);
        if ($institucionId <= 0) {
            abort(404);
        }

        if (!$isSuperAdmin && (int) $user->instituciones_id !== $institucionId) {
            abort(404);
        }

        $avgEvalCount = $this->parseEvalCount($materia->CantidadEvaluaciones ?? 4);

        return [$user, $materia, $avgEvalCount, $institucionId];
    }

    private function parseEvalCount($raw): int
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '') return 4;

        if (preg_match('/(\d+)/', $s, $m)) {
            $n = (int) $m[1];
        } else {
            $n = (int) $raw;
        }

        if ($n < 1 || $n > 4) return 4;
        return $n;
    }

    private function ensureEvaluacion(int $materiaId, int $numeroEval): object
    {
        $numeroEval = max(1, min(4, $numeroEval));

        $eval = DB::table('evaluaciones_materia')
            ->where('materias_id', $materiaId)
            ->where('numero_eval', $numeroEval)
            ->first();

        if ($eval) return $eval;

        $id = DB::table('evaluaciones_materia')->insertGetId([
            'materias_id' => $materiaId,
            'numero_eval' => $numeroEval,
            'nombre' => 'Evaluación ' . $numeroEval,
            'limite_teorico' => 30,
            'limite_practico' => 70,
            'modo_eval' => 3,
            'habilitada' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('evaluaciones_materia')->where('id', $id)->first();
    }

    private function ensureAsistenciaRubro(int $evaluacionId): void
    {
        $asistencia = DB::table('rubros_evaluacion')
            ->where('evaluacion_id', $evaluacionId)
            ->where('tipo', 'TEO')
            ->where('es_asistencia', 1)
            ->orderByDesc('habilitado')
            ->first();

        if ($asistencia) {
            $modo = (int) DB::table('evaluaciones_materia')->where('id', $evaluacionId)->value('modo_eval');
            if (!(int) $asistencia->habilitado && $modo <= 3) {
                DB::table('rubros_evaluacion')->where('id', $asistencia->id)->update([
                    'habilitado' => 1,
                    'max_puntos' => 10,
                    'updated_at' => now(),
                ]);
            }
            return;
        }

        DB::table('rubros_evaluacion')->insert([
            'evaluacion_id' => $evaluacionId,
            'tipo' => 'TEO',
            'nombre' => 'Asistencia',
            'max_puntos' => 10,
            'orden' => 9999,
            'es_asistencia' => 1,
            'ponderacion' => 10,
            'fijo_final' => 1,
            'habilitado' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function ensureRubroInInstitucion(Request $request, int $rubroId): object
    {
        $user = $request->user();
        if (!$user) {
            abort(404);
        }

        $isSuperAdmin = empty($user->instituciones_id);

        $rubro = DB::table('rubros_evaluacion as r')
            ->join('evaluaciones_materia as e', 'e.id', '=', 'r.evaluacion_id')
            ->join('materias', 'materias.id', '=', 'e.materias_id')
            ->join('plandeestudios', 'materias.plandeestudios_id', '=', 'plandeestudios.id')
            ->join('carreras', 'plandeestudios.carreras_id', '=', 'carreras.id')
            ->where('r.id', $rubroId)
            ->select([
                'r.*',
                'e.materias_id',
                'e.numero_eval',
                'e.limite_teorico',
                'e.limite_practico',
                'carreras.instituciones_id as instituciones_id',
            ])
            ->first();

        if (!$rubro) abort(404);

        $institucionId = (int) ($rubro->instituciones_id ?? 0);
        if ($institucionId <= 0) abort(404);

        if (!$isSuperAdmin && (int) $user->instituciones_id !== $institucionId) {
            abort(404);
        }

        return $rubro;
    }

    public function index(Request $request, int $materiaId)
    {
        [$user, $materia, $avgEvalCountFromMateria, $institucionId] = $this->ensureMateriaInInstitucion($request, $materiaId);

        $numeroEval = (int) $request->query('eval', 1);
        if ($numeroEval < 1 || $numeroEval > 4) $numeroEval = 1;

        $perPage = (int) $request->query('per_page', 50);
        if ($perPage < 1) $perPage = 50;
        if ($perPage > 200) $perPage = 200;

        $eval = $this->ensureEvaluacion($materiaId, $numeroEval);
        $this->ensureAsistenciaRubro($eval->id);

        $rubros = DB::table('rubros_evaluacion')
            ->where('evaluacion_id', $eval->id)
            ->where('habilitado', 1)
            ->orderByRaw("CASE WHEN tipo='TEO' THEN 0 ELSE 1 END")
            ->orderBy('fijo_final')
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        $query = DB::table('calificaciones')
            ->join('infoestudiantesifas', 'calificaciones.infoestudiantesifas_id', '=', 'infoestudiantesifas.id')
            ->join('estudiantesifas', 'infoestudiantesifas.estudiantesifas_id', '=', 'estudiantesifas.id')
            ->join('materias', 'calificaciones.materias_id', '=', 'materias.id')
            ->join('plandeestudios', 'materias.plandeestudios_id', '=', 'plandeestudios.id')
            ->join('carreras', 'plandeestudios.carreras_id', '=', 'carreras.id')
            ->leftJoin('anios', 'plandeestudios.anio_id', '=', 'anios.id')
            ->where('calificaciones.materias_id', $materiaId)
            ->where('carreras.instituciones_id', $institucionId)
            ->where('infoestudiantesifas.instituciones_id', $institucionId)
            ->select([
                'calificaciones.id',
                'calificaciones.infoestudiantesifas_id',
                'calificaciones.materias_id',
                'estudiantesifas.Ap_Paterno',
                'estudiantesifas.Ap_Materno',
                'estudiantesifas.Nombre as Nombres',
                'estudiantesifas.CI',
                'estudiantesifas.Foto',
                'infoestudiantesifas.InstrumentoMusical',
                'infoestudiantesifas.InstrumentoMusicalSecundario',
                'materias.Paralelo as MateriaParalelo',
                'plandeestudios.NombreMateria',
                'plandeestudios.SiglaMateria',
                'plandeestudios.LvlCurso',
                'anios.Anio',
                'carreras.CantidadEvaluaciones',
            ])
            ->orderByRaw("(estudiantesifas.Ap_Paterno IS NULL OR TRIM(estudiantesifas.Ap_Paterno)='') DESC")
            ->orderBy('estudiantesifas.Ap_Paterno')
            ->orderByRaw("(estudiantesifas.Ap_Materno IS NULL OR TRIM(estudiantesifas.Ap_Materno)='') DESC")
            ->orderBy('estudiantesifas.Ap_Materno')
            ->orderByRaw("(estudiantesifas.Nombre IS NULL OR TRIM(estudiantesifas.Nombre)='') DESC")
            ->orderBy('estudiantesifas.Nombre')
            ->orderBy('calificaciones.id');

        $paginator = $query->paginate($perPage);
        $items = $paginator->items();

        $infoIds = collect($items)->pluck('infoestudiantesifas_id')->values();
        $rubroIds = $rubros->pluck('id')->values();

        $notas = [];
        if ($infoIds->count() && $rubroIds->count()) {
            $notas = DB::table('notas_rubro')
                ->whereIn('infoestudiantesifas_id', $infoIds)
                ->whereIn('rubro_id', $rubroIds)
                ->select(['rubro_id', 'infoestudiantesifas_id', 'nota', 'valor_texto'])
                ->get();
        }

        $resultado = [
            'materia' => $materia,
            'evaluacion' => $eval,
            'rubros' => $rubros,
            'data' => $items,
            'notas' => $notas,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ];

        if ($request->boolean('anuales')) {
            $evaluaciones = DB::table('evaluaciones_materia')
                ->where('materias_id', $materiaId)
                ->whereBetween('numero_eval', [1, $avgEvalCountFromMateria])
                ->where('numero_eval', '<>', $numeroEval)
                ->orderBy('numero_eval')
                ->get();
            $rubrosAnuales = DB::table('rubros_evaluacion')
                ->whereIn('evaluacion_id', $evaluaciones->pluck('id'))
                ->where('habilitado', 1)
                ->where('clase', 'NOTA')
                ->get();
            $notasAnuales = DB::table('notas_rubro')
                ->whereIn('infoestudiantesifas_id', $infoIds)
                ->whereIn('rubro_id', $rubrosAnuales->pluck('id'))
                ->select(['rubro_id', 'infoestudiantesifas_id', 'nota'])
                ->get()
                ->groupBy('rubro_id');
            $resultado['otras_evaluaciones'] = $evaluaciones->map(function ($evaluacion) use ($rubrosAnuales, $notasAnuales) {
                $rubros = $rubrosAnuales->where('evaluacion_id', $evaluacion->id)->values();
                return [
                    'evaluacion' => $evaluacion,
                    'rubros' => $rubros,
                    'notas' => $rubros->flatMap(fn ($rubro) => $notasAnuales->get($rubro->id, collect()))->values(),
                ];
            })->values();
        }

        return response()->json($resultado);
    }

    public function storeRubro(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Usuario inválido'], 422);
        }

        $validated = $request->validate([
            'materias_id' => ['required', 'integer'],
            'numero_eval' => ['required', 'integer', 'min:1', 'max:4'],
            'tipo' => ['required', 'in:TEO,PRA'],
            'clase' => ['nullable', 'in:NOTA,TEXTO'],
            'nombre' => ['required', 'string', 'max:150'],
            'max_puntos' => ['required', 'integer', 'min:1', 'max:1000'],
            'orden' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'ponderacion' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'fijo_final' => ['nullable', 'boolean'],
        ]);

        $materiaId = (int) $validated['materias_id'];
        // valida pertenencia
        $this->ensureMateriaInInstitucion($request, $materiaId);

        $eval = $this->ensureEvaluacion($materiaId, (int) $validated['numero_eval']);
        $this->ensureAsistenciaRubro($eval->id);

        $modo = (int) ($eval->modo_eval ?? 3);
        $tipo = $validated['tipo'];
        $clase = $validated['clase'] ?? 'NOTA';

        // En modos 1/2 se fuerza max_puntos
        $max = (int) $validated['max_puntos'];
        if ($clase === 'TEXTO') {
            $max = 1;
        } elseif ($modo === 1 || $modo === 4) {
            $max = 100;
        } elseif ($modo === 2 || $modo === 5) {
            $max = $tipo === 'TEO' ? 30 : 70;
        }
        if ($clase === 'NOTA' && $modo >= 4 && !isset($validated['ponderacion'])) {
            return response()->json(['message' => 'Indica la ponderación del rubro'], 422);
        }

        $id = DB::table('rubros_evaluacion')->insertGetId([
            'evaluacion_id' => $eval->id,
            'tipo' => $tipo,
            'clase' => $clase,
            'nombre' => $validated['nombre'],
            'max_puntos' => $max,
            'orden' => (int) ($validated['orden'] ?? 1),
            'es_asistencia' => 0,
            'ponderacion' => $clase === 'NOTA' ? ($validated['ponderacion'] ?? null) : null,
            'fijo_final' => $validated['fijo_final'] ?? false,
            'habilitado' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'rubro' => DB::table('rubros_evaluacion')->where('id', $id)->first(),
            'evaluacion' => $eval,
        ], 201);
    }

    public function updateRubro(Request $request, int $rubroId)
    {
        $rubro = $this->ensureRubroInInstitucion($request, $rubroId);

        $validated = $request->validate([
            'tipo' => ['required', 'in:TEO,PRA'],
            'nombre' => ['required', 'string', 'max:150'],
            'max_puntos' => ['required', 'integer', 'min:1', 'max:1000'],
            'orden' => ['required', 'integer', 'min:1', 'max:9999'],
            'ponderacion' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'fijo_final' => ['nullable', 'boolean'],
        ]);

        // si es asistencia, mantener tipo=TEO y max=10 y orden al final
        $isAsistencia = (int) ($rubro->es_asistencia ?? 0) === 1;

        $eval = DB::table('evaluaciones_materia')->where('id', $rubro->evaluacion_id)->first();
        $modo = (int) ($eval->modo_eval ?? 3);

        $tipo = $validated['tipo'];
        $max = (int) $validated['max_puntos'];
        $orden = (int) $validated['orden'];
        if ($rubro->clase === 'NOTA' && $modo >= 4 && !isset($validated['ponderacion'])) {
            return response()->json(['message' => 'Indica la ponderación del rubro'], 422);
        }

        if ($rubro->clase === 'TEXTO') {
            $max = 1;
        } elseif ($isAsistencia) {
            $tipo = 'TEO';
            $max = 10;
        } else {
            if ($modo === 1 || $modo === 4) {
                $max = 100;
            } elseif ($modo === 2 || $modo === 5) {
                $max = $tipo === 'TEO' ? 30 : 70;
            }
        }

        DB::table('rubros_evaluacion')
            ->where('id', $rubroId)
            ->update([
                'tipo' => $tipo,
                'nombre' => $validated['nombre'],
                'max_puntos' => $max,
                'orden' => $orden,
                'ponderacion' => $rubro->clase === 'NOTA' ? ($validated['ponderacion'] ?? $rubro->ponderacion) : null,
                'fijo_final' => $validated['fijo_final'] ?? $rubro->fijo_final,
                'updated_at' => now(),
            ]);

        return response()->json([
            'rubro' => DB::table('rubros_evaluacion')->where('id', $rubroId)->first(),
        ]);
    }

    public function reordenarRubros(Request $request)
    {
        $validated = $request->validate([
            'materias_id' => ['required', 'integer'],
            'numero_eval' => ['required', 'integer', 'min:1', 'max:4'],
            'tipo' => ['required', 'in:TEO,PRA'],
            'rubros' => ['required', 'array', 'min:1', 'max:9999'],
            'rubros.*' => ['required', 'integer', 'distinct'],
        ]);

        $this->ensureMateriaInInstitucion($request, (int) $validated['materias_id']);
        $eval = DB::table('evaluaciones_materia')
            ->where('materias_id', $validated['materias_id'])
            ->where('numero_eval', $validated['numero_eval'])
            ->first();
        if (!$eval) {
            return response()->json(['message' => 'No existe la evaluación'], 404);
        }

        return DB::transaction(function () use ($validated, $eval) {
            $actuales = DB::table('rubros_evaluacion')
                ->where('evaluacion_id', $eval->id)
                ->where('tipo', $validated['tipo'])
                ->where('habilitado', 1)
                ->lockForUpdate()
                ->get(['id', 'fijo_final']);
            $idsActuales = $actuales->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->sort()->values()->all();
            $ids = array_map('intval', $validated['rubros']);
            $ordenados = $ids;
            sort($ordenados);
            if ($idsActuales !== $ordenados) {
                return response()->json(['message' => 'Los rubros cambiaron. Recarga el registro antes de reordenar.'], 409);
            }
            $fijos = $actuales->pluck('fijo_final', 'id');
            $enFijos = false;
            foreach ($ids as $id) {
                if ($fijos[$id]) $enFijos = true;
                elseif ($enFijos) return response()->json(['message' => 'Los rubros fijados deben permanecer al final'], 422);
            }

            $ordenNormal = 0;
            $ordenFijo = 599;
            foreach ($ids as $id) {
                DB::table('rubros_evaluacion')->where('id', $id)->update([
                    'orden' => $fijos[$id] ? ++$ordenFijo : ++$ordenNormal,
                    'updated_at' => now(),
                ]);
            }

            return response()->json(['ok' => true]);
        });
    }

    public function deleteRubro(Request $request, int $rubroId)
    {
        $rubro = $this->ensureRubroInInstitucion($request, $rubroId);

        $modo = (int) DB::table('evaluaciones_materia')->where('id', $rubro->evaluacion_id)->value('modo_eval');
        if ((int) ($rubro->es_asistencia ?? 0) === 1 && $modo <= 3) {
            return response()->json(['message' => 'No se puede eliminar el rubro de asistencia'], 422);
        }

        DB::table('rubros_evaluacion')
            ->where('id', $rubroId)
            ->update([
                'habilitado' => 0,
                'updated_at' => now(),
            ]);

        return response()->json(['ok' => true]);
    }

    public function updateEvaluacion(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Usuario inválido'], 422);
        }

        $validated = $request->validate([
            'materias_id' => ['required', 'integer'],
            'numero_eval' => ['required', 'integer', 'min:1', 'max:4'],
            'modo_eval' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $materiaId = (int) $validated['materias_id'];
        $this->ensureMateriaInInstitucion($request, $materiaId);

        $eval = $this->ensureEvaluacion($materiaId, (int) $validated['numero_eval']);
        $this->ensureAsistenciaRubro($eval->id);

        $modo = (int) $validated['modo_eval'];

        DB::transaction(function () use ($eval, $modo) {
            DB::table('evaluaciones_materia')
                ->where('id', $eval->id)
                ->update([
                    'modo_eval' => $modo,
                    'updated_at' => now(),
                ]);

            if ($modo === 1 || $modo === 4) {
                DB::table('rubros_evaluacion')
                    ->where('evaluacion_id', $eval->id)
                    ->where('habilitado', 1)
                    ->where('es_asistencia', 0)
                    ->where('clase', 'NOTA')
                    ->update(['max_puntos' => 100, 'updated_at' => now()]);
            } elseif ($modo === 2 || $modo === 5) {
                DB::table('rubros_evaluacion')
                    ->where('evaluacion_id', $eval->id)
                    ->where('habilitado', 1)
                    ->where('es_asistencia', 0)
                    ->where('clase', 'NOTA')
                    ->where('tipo', 'TEO')
                    ->update(['max_puntos' => 30, 'updated_at' => now()]);

                DB::table('rubros_evaluacion')
                    ->where('evaluacion_id', $eval->id)
                    ->where('habilitado', 1)
                    ->where('es_asistencia', 0)
                    ->where('clase', 'NOTA')
                    ->where('tipo', 'PRA')
                    ->update(['max_puntos' => 70, 'updated_at' => now()]);
            }

            $this->ensureAsistenciaRubro($eval->id);
            if ($modo >= 4) {
                DB::table('rubros_evaluacion')
                    ->where('evaluacion_id', $eval->id)->where('es_asistencia', 1)
                    ->where('habilitado', 1)->whereNull('ponderacion')
                    ->update(['ponderacion' => 10, 'updated_at' => now()]);
                $this->inicializarPonderaciones($eval->id, $eval);
            }
        });

        return response()->json([
            'evaluacion' => DB::table('evaluaciones_materia')->where('id', $eval->id)->first(),
        ]);
    }

    private function inicializarPonderaciones(int $evaluacionId, object $eval): void
    {
        foreach (['TEO' => (int) $eval->limite_teorico, 'PRA' => (int) $eval->limite_practico] as $tipo => $limite) {
            $rubros = DB::table('rubros_evaluacion')
                ->where('evaluacion_id', $evaluacionId)->where('tipo', $tipo)->where('habilitado', 1)->where('clase', 'NOTA')
                ->orderBy('orden')->orderBy('id')->get();
            $sinPeso = $rubros->whereNull('ponderacion')->values();
            if ($sinPeso->isEmpty()) continue;

            $usado = (int) round($rubros->whereNotNull('ponderacion')->sum('ponderacion') * 100);
            $disponible = max(0, $limite * 100 - $usado);
            $base = intdiv($disponible, $sinPeso->count());
            $resto = $disponible % $sinPeso->count();
            foreach ($sinPeso as $index => $rubro) {
                DB::table('rubros_evaluacion')->where('id', $rubro->id)->update([
                    'ponderacion' => ($base + ($index < $resto ? 1 : 0)) / 100,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function bulkSave(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Usuario inválido'], 422);
        }

        $validated = $request->validate([
            'materias_id' => ['required', 'integer'],
            'numero_eval' => ['required', 'integer', 'min:1', 'max:4'],
            'items' => ['required', 'array', 'min:1', 'max:5000'],
            'items.*.infoestudiantesifas_id' => ['required', 'integer'],
            'items.*.rubro_id' => ['required', 'integer'],
            'items.*.nota' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'items.*.valor_texto' => ['nullable', 'string', 'max:5000'],
        ]);

        $materiaId = (int) $validated['materias_id'];
        $numeroEval = (int) $validated['numero_eval'];

        [, , , $institucionId] = $this->ensureMateriaInInstitucion($request, $materiaId);

        $eval = $this->ensureEvaluacion($materiaId, $numeroEval);
        $this->ensureAsistenciaRubro($eval->id);

        $rubros = DB::table('rubros_evaluacion')
            ->where('evaluacion_id', $eval->id)
            ->where('habilitado', 1)
            ->get()
            ->keyBy('id');

        $items = $validated['items'];

        // Validar que todos los infoestudiantesifas_id pertenecen a la misma institución y a esta materia
        $infoIds = collect($items)->pluck('infoestudiantesifas_id')->unique()->map(fn ($v) => (int) $v)->values();
        if ($infoIds->count() === 0) {
            return response()->json(['message' => 'items vacío'], 422);
        }

        $allowedInfoCount = DB::table('calificaciones')
            ->join('infoestudiantesifas', 'calificaciones.infoestudiantesifas_id', '=', 'infoestudiantesifas.id')
            ->where('calificaciones.materias_id', $materiaId)
            ->where('infoestudiantesifas.instituciones_id', $institucionId)
            ->whereIn('infoestudiantesifas.id', $infoIds)
            ->distinct('infoestudiantesifas.id')
            ->count('infoestudiantesifas.id');

        if ($allowedInfoCount !== $infoIds->count()) {
            return response()->json(['message' => 'Uno o más estudiantes no pertenecen a la institución/materia'], 403);
        }

        foreach ($items as $it) {
            $rubro = $rubros->get((int) $it['rubro_id']);
            if (!$rubro) {
                return response()->json(['message' => 'Uno o más rubros no pertenecen a esta evaluación o están deshabilitados'], 422);
            }
            $esTexto = $rubro->clase === 'TEXTO';
            $clave = $esTexto ? 'valor_texto' : 'nota';
            $otraClave = $esTexto ? 'nota' : 'valor_texto';
            if (!array_key_exists($clave, $it) || array_key_exists($otraClave, $it)) {
                return response()->json(['message' => 'El valor no corresponde al tipo de columna'], 422);
            }
            if (!$esTexto && $it['nota'] !== null && (int) $it['nota'] > (int) $rubro->max_puntos) {
                return response()->json(['message' => 'Una nota supera el máximo de su rubro'], 422);
            }
        }

        DB::beginTransaction();
        try {
            foreach ($items as $it) {
                $rubroId = (int) $it['rubro_id'];
                $infoId = (int) $it['infoestudiantesifas_id'];
                DB::table('notas_rubro')->upsert([[
                    'rubro_id' => $rubroId,
                    'infoestudiantesifas_id' => $infoId,
                    'nota' => $it['nota'] ?? null,
                    'valor_texto' => $it['valor_texto'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]], ['rubro_id', 'infoestudiantesifas_id'], ['nota', 'valor_texto', 'updated_at']);
            }

            DB::commit();
            return response()->json(['ok' => true]);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }
}
