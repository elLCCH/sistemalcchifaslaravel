<?php

namespace App\Http\Controllers;

use App\Models\Anios;
use App\Models\Calificaciones;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class PublicHorariosController extends Controller
{
    


    /**
     * Cursos para la gestión (anio_id) agrupados por (LvlCurso, Paralelo, Turno)
     * Incluye materias individuales con nombre/sigla desde plandeestudios.
     */
    public function cursos(Request $request)
    {
        $anioId = $request->input('Anio_id') ?? $request->input('anio_id');
        $institucionId = $request->input('instituciones_id') ?? $request->input('Instituciones_id') ?? $request->input('institucion_id');
        if (!$anioId) {
            return response()->json(['message' => 'Anio_id es requerido'], 422);
        }

        $query = DB::table('materias')
            ->join('plandeestudios', 'materias.plandeestudios_id', '=', 'plandeestudios.id')
            ->join('carreras', 'plandeestudios.carreras_id', '=', 'carreras.id')
            ->join('instituciones', 'carreras.instituciones_id', '=', 'instituciones.id')
            ->where('plandeestudios.anio_id', '=', $anioId)
            ->select([
                'materias.id as materia_id',
                'materias.Paralelo as Paralelo',
                'materias.Turno as Turno',
                'plandeestudios.LvlCurso as LvlCurso',
                'plandeestudios.NombreMateria as NombreMateria',
                'plandeestudios.SiglaMateria as SiglaMateria',
                'plandeestudios.ModoMateria as ModoMateria',
                'plandeestudios.RangoLvlCurso as RangoLvlCurso',
                'plandeestudios.Rango as Rango',
                'instituciones.id as instituciones_id',
                'instituciones.Nombre as institucion_nombre',
                'instituciones.Logo as institucion_logo',
                'carreras.Nivel as NivelCarrera',
            ])
            ->orderBy('plandeestudios.RangoLvlCurso')
            ->orderBy('plandeestudios.Rango')
            ->orderBy('plandeestudios.NombreMateria')
            ->orderBy('instituciones.Nombre');

        if ($institucionId) {
            $query->where('instituciones.id', '=', $institucionId);
        }

        $rows = $query->get();

        $cursos = [];
        foreach ($rows as $row) {
            $key = ($row->instituciones_id ?? '') . '|' . ($row->LvlCurso ?? '') . '|' . ($row->Paralelo ?? '') . '|' . ($row->Turno ?? '');

            if (!isset($cursos[$key])) {
                $nivelCurso = trim(($row->LvlCurso ?? '') . ' ' . ($row->Paralelo ?? ''));
                $cursos[$key] = [
                    'key' => $key,
                    'Anio_id' => (string) $anioId,
                    'LvlCurso' => $row->LvlCurso,
                    'Paralelo' => $row->Paralelo,
                    'Turno' => $row->Turno,
                    'instituciones_id' => (int) $row->instituciones_id,
                    'institucion_nombre' => $row->institucion_nombre,
                    'institucion_logo' => $row->institucion_logo,
                    'NivelCarrera' => $row->NivelCarrera,
                    // Compatibilidad con UI legacy
                    'NivelCurso' => $nivelCurso,
                    'materias' => [],
                ];
            }

            $cursos[$key]['materias'][] = [
                'materia_id' => (int) $row->materia_id,
                'NombreMateria' => $row->NombreMateria,
                'SiglaMateria' => $row->SiglaMateria,
                'ModoMateria' => $row->ModoMateria,
            ];
        }

        return array_values($cursos);
    }

    /**
     * Lista estudiantes únicos asignados a un curso (LvlCurso+Paralelo+Turno) en una gestión.
     */
    public function estudiantesCurso(Request $request)
    {
        $anioId = $request->input('Anio_id') ?? $request->input('anio_id');
        $lvlCurso = $request->input('LvlCurso') ?? $request->input('lvlCurso');
        $paralelo = $request->input('Paralelo') ?? $request->input('paralelo');
        $turno = $request->input('Turno') ?? $request->input('turno');
        $institucionId = $request->input('instituciones_id') ?? $request->input('Instituciones_id') ?? $request->input('institucion_id');

        if (!$anioId || !$lvlCurso || !$paralelo || !$turno) {
            return response()->json(['message' => 'Anio_id, LvlCurso, Paralelo y Turno son requeridos'], 422);
        }

       $q = $this->buildEstudiantesQuery()

            ->where('plandeestudios.anio_id', 1)

            ->where('plandeestudios.LvlCurso', $lvlCurso)

            ->where('infoestudiantesifas.Turno', $turno)

            ->where('infoestudiantesifas.Paralelo_Solicitado', $paralelo)

            ->orderBy('estudiantesifas.Ap_Paterno')
            ->orderBy('estudiantesifas.Ap_Materno')
            ->orderBy('estudiantesifas.Nombre');

        if ($institucionId) {
            $q->where('carreras.instituciones_id', $institucionId);
        }

        return $q->get();

    }

    /**
     * Lista estudiantes únicos de toda la gestión (mezcla de todos los cursos).
     */
    public function estudiantesGestion(Request $request)
    {
        $anioId = $request->input('Anio_id') ?? $request->input('anio_id');
        $institucionId = $request->input('instituciones_id') ?? $request->input('Instituciones_id') ?? $request->input('institucion_id');
        if (!$anioId) {
            return response()->json(['message' => 'Anio_id es requerido'], 422);
        }

        $q = $this->buildEstudiantesQuery()
            ->where('plandeestudios.anio_id', '=', $anioId)
            ->orderBy('estudiantesifas.Ap_Paterno')
            ->orderBy('estudiantesifas.Ap_Materno')
            ->orderBy('estudiantesifas.Nombre');

        if ($institucionId) {
            $q->where('carreras.instituciones_id', '=', $institucionId);
        }

        return $q->get();
    }

    /**
     * Centralizador general por gestión, nivel, paralelo e institución.
     */
    public function centralizadorGeneral(Request $request)
    {
        $anioId = $request->input('Anio_id') ?? $request->input('anio_id');
        $lvlCurso = trim((string) ($request->input('LvlCurso') ?? $request->input('lvl_curso') ?? $request->input('lvlCurso') ?? ''));
        $paralelo = trim((string) ($request->input('Paralelo') ?? $request->input('paralelo') ?? ''));
        $institucionId = $request->input('instituciones_id') ?? $request->input('Instituciones_id') ?? $request->input('institucion_id');
        $resolucion = trim((string) $request->input('resolucion', ''));

        if (!$anioId || $lvlCurso === '' || $paralelo === '') {
            return response()->json([
                'message' => 'Anio_id, LvlCurso y Paralelo son requeridos',
            ], 422);
        }

        $query = DB::table('calificaciones as c')
            ->join('infoestudiantesifas as ie', 'ie.id', '=', 'c.infoestudiantesifas_id')
            ->join('estudiantesifas as e', 'e.id', '=', 'ie.estudiantesifas_id')
            ->join('materias as m', 'm.id', '=', 'c.materias_id')
            ->join('plandeestudios as pe', 'pe.id', '=', 'm.plandeestudios_id')
            ->join('carreras as ca', 'ca.id', '=', 'pe.carreras_id')
            ->select([
                'ie.instituciones_id',
                'pe.anio_id',
                'ie.id as infoestudiante_id',
                'e.id as estudiante_id',
                DB::raw("CONCAT(COALESCE(e.Ap_Paterno, ''), ' ', COALESCE(e.Ap_Materno, ''), ' ', COALESCE(e.Nombre, '')) as Estudiante"),
                'e.CI','e.Sexo',
                'pe.LvlCurso',
                'm.Paralelo',
                'm.Turno',
                'pe.NombreMateria',
                'pe.SiglaMateria',
                'pe.Rango',
                'c.Promedio',
                'c.PruebaRecuperacion',
                'c.EstadoRegistroMateria',
                'ie.Observacion',
                'ie.InstrumentoMusical as Especialidad',
                'ca.NombreCarrera as Carrera',
                'ca.Capacitacion',
                'ca.Area',
                'ca.Resolucion',
                'ca.Nivel as NivelCarrera',
                'ca.Regimen',
            ])
            ->where('pe.anio_id', '=', $anioId)
            ->where('pe.LvlCurso', '=', $lvlCurso)
            ->where('m.Paralelo', '=', $paralelo)
            ->orderBy('pe.RangoLvlCurso')
            ->orderBy('pe.LvlCurso')
            ->orderBy('m.Paralelo')
            ->orderByRaw("TRIM(COALESCE(e.Ap_Paterno, ''))")
            ->orderByRaw("TRIM(COALESCE(e.Ap_Materno, ''))")
            ->orderByRaw("TRIM(COALESCE(e.Nombre, ''))")
            ->orderBy('pe.Rango')
            ->orderBy('pe.NombreMateria');

        if ($institucionId) {
            $query->where(function ($sub) use ($institucionId) {
                $sub->where('ie.instituciones_id', '=', $institucionId)
                    ->orWhere('ca.instituciones_id', '=', $institucionId);
            });
        }
        if ($resolucion !== '') {
            $query->whereRaw("TRIM(COALESCE(ca.Resolucion, '')) = ?", [$resolucion]);
        }

        $rows = $query->get()->map(function ($row) {
            $row->Estudiante = trim(preg_replace('/\s+/', ' ', (string) ($row->Estudiante ?? '')));
            return $row;
        })->values();

        $firmasDocentesQuery = DB::table('materias as m')
            ->join('plandeestudios as pe', 'pe.id', '=', 'm.plandeestudios_id')
            ->join('carreras as ca', 'ca.id', '=', 'pe.carreras_id')
            ->leftJoin('planteldocentesmaterias as pdm', 'pdm.materias_id', '=', 'm.id')
            ->leftJoin('planteldocentes as pd', 'pd.id', '=', 'pdm.planteldocentes_id')
            ->select([
                'pe.NombreMateria',
                'pe.SiglaMateria',
                'pe.TipoMateria',
                'pe.ModoMateria',
                'pe.Rango',
                'pd.Nombres as NombresDocente',
                'pd.Apellidos as ApellidosDocente',
                DB::raw("TRIM(CONCAT(COALESCE(pd.Nombres, ''), ' ', COALESCE(pd.Apellidos, ''))) as Docente"),
            ])
            ->where('pe.anio_id', '=', $anioId)
            ->where('pe.LvlCurso', '=', $lvlCurso)
            ->where('m.Paralelo', '=', $paralelo)
            ->where(function ($query) {
                $query->whereNotIn('pe.ModoMateria', [
                    'MODO INSTRUMENTOS DE ESPECIALIDAD',
                    'MODO PRÁCTICA DE CONJUNTOS',
                    'MODO INSTRUMENTO COMPLEMENTARIO',
                ])->orWhereNull('pe.ModoMateria')
                    ->orWhere(function ($subquery) {
                        $subquery->where('pe.ModoMateria', '=', 'MODO INSTRUMENTOS DE ESPECIALIDAD')
                            ->where('pe.NombreMateria', 'not like', '%INSTRUMENTO DE ESPECIALIDAD%');
                    });
            })
            ->whereNotNull('pd.id')
            ->orderBy('pe.Rango')
            ->orderBy('pe.NombreMateria');

        if ($institucionId) {
            $firmasDocentesQuery->where('ca.instituciones_id', '=', $institucionId);
        }
        if ($resolucion !== '') {
            $firmasDocentesQuery->whereRaw("TRIM(COALESCE(ca.Resolucion, '')) = ?", [$resolucion]);
        }

        $firmasDocentes = $firmasDocentesQuery->get()
            ->map(function ($row) {
                $row->NombreMateria = trim((string) ($row->NombreMateria ?? ''));
                $row->TipoMateria = trim((string) ($row->TipoMateria ?? ''));
                $row->ModoMateria = trim((string) ($row->ModoMateria ?? ''));
                $row->Docente = trim((string) ($row->Docente ?? ''));
                return $row;
            })
            ->filter(function ($row) {
                return $row->NombreMateria !== '' && $row->Docente !== '';
            })
            ->unique(function ($row) {
                return ($row->NombreMateria ?? '') . '|' . ($row->SiglaMateria ?? '') . '|' . ($row->TipoMateria ?? '') . '|' . ($row->ModoMateria ?? '') . '|' . ($row->Docente ?? '');
            })
            ->values();

        $firmasDocentesInscripcionQuery = DB::table('materias as m')
            ->join('plandeestudios as pe', 'pe.id', '=', 'm.plandeestudios_id')
            ->join('carreras as ca', 'ca.id', '=', 'pe.carreras_id')
            ->join('calificaciones as c', 'c.materias_id', '=', 'm.id')
            ->join('infoestudiantesifas as ie', 'ie.id', '=', 'c.infoestudiantesifas_id')
            ->leftJoin('planteldocentes as pd', function ($join) {
                $join->on(function ($query) {
                    $query->where(function ($subquery) {
                        $subquery->where('pe.ModoMateria', '=', 'MODO INSTRUMENTOS DE ESPECIALIDAD')
                            ->whereColumn('pd.id', '=', 'ie.planteldocadmins_id');
                    })->orWhere(function ($subquery) {
                        $subquery->where('pe.ModoMateria', '=', 'MODO PRÁCTICA DE CONJUNTOS')
                            ->whereColumn('pd.id', '=', 'ie.planteldocadmins_idPC');
                    })->orWhere(function ($subquery) {
                        $subquery->where('pe.ModoMateria', '=', 'MODO INSTRUMENTO COMPLEMENTARIO')
                            ->whereColumn('pd.id', '=', 'ie.planteldocadmins_idOtros');
                    });
                });
            })
            ->select([
                'pe.NombreMateria',
                'pe.SiglaMateria',
                'pe.TipoMateria',
                'pe.ModoMateria',
                'ie.InstrumentoMusical as Especialidad',
                'ie.InstrumentoMusicalSecundario as InstrumentoSecundario',
                'pe.Rango',
                'pd.Nombres as NombresDocente',
                'pd.Apellidos as ApellidosDocente',
                DB::raw("TRIM(CONCAT(COALESCE(pd.Nombres, ''), ' ', COALESCE(pd.Apellidos, ''))) as Docente"),
            ])
            ->where('pe.anio_id', '=', $anioId)
            ->where('pe.LvlCurso', '=', $lvlCurso)
            ->where('m.Paralelo', '=', $paralelo)
            ->where(function ($query) {
                $query->whereIn('pe.ModoMateria', [
                    'MODO PRÁCTICA DE CONJUNTOS',
                    'MODO INSTRUMENTO COMPLEMENTARIO',
                ])->orWhere(function ($subquery) {
                    $subquery->where('pe.ModoMateria', '=', 'MODO INSTRUMENTOS DE ESPECIALIDAD')
                        ->where('pe.NombreMateria', 'like', '%INSTRUMENTO DE ESPECIALIDAD%');
                });
            })
            ->whereNotNull('pd.id')
            ->orderBy('pe.Rango')
            ->orderBy('pe.NombreMateria');

        if ($institucionId) {
            $firmasDocentesInscripcionQuery->where(function ($subquery) use ($institucionId) {
                $subquery->where('ie.instituciones_id', '=', $institucionId)
                    ->orWhere('ca.instituciones_id', '=', $institucionId);
            });
        }
        if ($resolucion !== '') {
            $firmasDocentesInscripcionQuery->whereRaw("TRIM(COALESCE(ca.Resolucion, '')) = ?", [$resolucion]);
        }

        $firmasDocentes = $firmasDocentes
            ->concat($firmasDocentesInscripcionQuery->get()->map(function ($row) {
                $row->NombreMateria = trim((string) ($row->NombreMateria ?? ''));
                $row->TipoMateria = trim((string) ($row->TipoMateria ?? ''));
                $row->ModoMateria = trim((string) ($row->ModoMateria ?? ''));
                $row->Especialidad = trim((string) ($row->Especialidad ?? ''));
                $row->InstrumentoSecundario = trim((string) ($row->InstrumentoSecundario ?? ''));
                $row->Docente = trim((string) ($row->Docente ?? ''));
                return $row;
            })->filter(function ($row) {
                return $row->NombreMateria !== '' && $row->Docente !== '';
            }))
            ->unique(function ($row) {
                $instrumentoSecundario = ($row->ModoMateria ?? '') === 'MODO INSTRUMENTO COMPLEMENTARIO'
                    ? ($row->InstrumentoSecundario ?? '')
                    : '';
                return ($row->NombreMateria ?? '') . '|' . ($row->SiglaMateria ?? '') . '|' . ($row->TipoMateria ?? '') . '|' . ($row->ModoMateria ?? '') . '|' . ($row->Especialidad ?? '') . '|' . $instrumentoSecundario . '|' . ($row->Docente ?? '');
            })
            ->values();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'anio_id' => (int) $anioId,
                'lvl_curso' => $lvlCurso,
                'paralelo' => $paralelo,
                'institucion_id' => $institucionId !== null && $institucionId !== '' ? (int) $institucionId : null,
                'total' => $rows->count(),
                'firmas_docentes' => $firmasDocentes,
            ],
        ]);
    }

   private function buildEstudiantesQuery()
    {
        return \App\Models\InfoEstudiantesIfas::query()

            // ===== RELACIÓN ESTUDIANTE =====
            ->join('estudiantesifas', 
                'infoestudiantesifas.estudiantesifas_id', 
                '=', 
                'estudiantesifas.id'
            )

            // ===== CALIFICACIONES (OPCIONAL) =====
            ->leftJoin('calificaciones', 
                'infoestudiantesifas.id', 
                '=', 
                'calificaciones.infoestudiantesifas_id'
            )

            // ===== MATERIAS =====
            ->leftJoin('materias', 
                'calificaciones.materias_id', 
                '=', 
                'materias.id'
            )

            // ===== PLAN DE ESTUDIOS =====
            ->leftJoin('plandeestudios', 
                'materias.plandeestudios_id', 
                '=', 
                'plandeestudios.id'
            )

            // ===== CARRERAS =====
            ->leftJoin('carreras', 
                'plandeestudios.carreras_id', 
                '=', 
                'carreras.id'
            )

            // ===== ADMINISTRATIVOS =====
            ->leftJoin('planteldocentes as docE', 
                'infoestudiantesifas.planteldocadmins_id', 
                '=', 
                'docE.id'
            )

            ->leftJoin('planteldocentes as docPC', 
                'infoestudiantesifas.planteldocadmins_idPC', 
                '=', 
                'docPC.id'
            )

            // ===== CAMPOS =====
            ->select([

                'infoestudiantesifas.id as id',

                // DATOS ESTUDIANTE
                'estudiantesifas.Ap_Paterno',
                'estudiantesifas.Ap_Materno',
                'estudiantesifas.Nombre',
                'estudiantesifas.CI',
                'estudiantesifas.Sexo',
                'estudiantesifas.Celular',
                'estudiantesifas.FechaNac',

                // INFO MATRÍCULA
                'infoestudiantesifas.Turno',
                'infoestudiantesifas.Categoria',
                'infoestudiantesifas.Observacion',
                'infoestudiantesifas.Paralelo_Solicitado',
                'infoestudiantesifas.InstrumentoMusical as Especialidad',

                // ADMINISTRADOR
                'docE.Nombres as NombreAdmin',
                'docE.Apellidos as Ap_Admin',
                'docE.CelularTrabajo as CelularAdmin',

                // ADMIN PC
                'docPC.Nombres as NombreAdminPC',
                'docPC.Apellidos as Ap_AdminPC',
                'docPC.CelularTrabajo as CelularAdminPC',

                // CAMPOS CALCULADOS
                // \DB::raw("'REGULAR' as Arrastre"),

                // \DB::raw("
                //     TIMESTAMPDIFF(
                //         YEAR,
                //         estudiantesifas.FechaNac,
                //         CURDATE()
                //     ) as Edad
                // ")
            ])

            // evita duplicados por múltiples materias
            ->distinct();
    }

}
