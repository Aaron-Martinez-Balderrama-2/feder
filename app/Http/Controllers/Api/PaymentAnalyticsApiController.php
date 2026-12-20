<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseAttendance;
use App\Models\Enrollment;
use App\Models\EntrepreneurProfile;
use App\Models\EvaluationAttempt;
use App\Models\FairParticipation;
use App\Models\PageVisit;
use App\Models\SocialOrganization;
use App\Models\UsageSession;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentAnalyticsApiController extends Controller
{
    /**
     * Inscripción gratuita a curso (ACID + Prerrequisitos + Control de cupos).
     */
    public function enrollCheckout(Request $request, Course $course, EnrollmentService $service): JsonResponse
    {
        $result = $service->enroll($request->user()->id, $course->id);

        if (!$result['ok']) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    /**
     * CU7 & CU8 + INF513 Req 8: Métricas LMS, demografía, impacto social y reportes reales.
     */
    public function dashboardMetrics(Request $request): JsonResponse
    {
        $periodId = $request->input('period_id');
        $categoryId = $request->input('category_id');

        $coursesQuery = Course::with(['category:id,nombre', 'period:id,nombre,codigo'])
            ->withCount(['enrollments' => fn ($q) => $q->whereIn('estado', ['activa', 'completada'])]);

        if ($periodId) {
            $coursesQuery->where('periodo_id', (int) $periodId);
        }
        if ($categoryId) {
            $coursesQuery->where('categoria_id', (int) $categoryId);
        }

        $coursesList = $coursesQuery->orderByDesc('enrollments_count')->get();

        $courseReportRows = $coursesList->map(function (Course $c) {
            $classIds = $c->classes()->pluck('clases.id')->all();
            $attCount = count($classIds) > 0
                ? CourseAttendance::whereIn('clase_id', $classIds)->whereIn('estado', ['presente', 'tardanza', 'justificado'])->count()
                : 0;

            $expectedAttendances = max(1, count($classIds) * max(1, (int) $c->enrollments_count));
            $attRate = count($classIds) > 0 && $c->enrollments_count > 0
                ? min(100, (int) round(($attCount / $expectedAttendances) * 100))
                : 0;

            $certs = Certificate::where('estado', 'valido')
                ->whereHas('enrollment', fn ($q) => $q->where('curso_id', $c->id))
                ->count();
            $usageSeconds = (int) UsageSession::where('curso_id', $c->id)->sum('segundos');

            return [
                'id' => $c->id,
                'title' => $c->titulo,
                'category' => $c->category?->nombre ?? 'General',
                'period' => $c->period?->codigo ?? 'Actual',
                'modality' => $c->modalidad,
                'capacity' => (int) $c->cupo_maximo,
                'enrollments_count' => (int) $c->enrollments_count,
                'occupancy_pct' => $c->cupo_maximo > 0 ? (int) round(($c->enrollments_count / $c->cupo_maximo) * 100) : 0,
                'attendance_count' => $attCount,
                'attendance_rate_pct' => $attRate,
                'progress_pct' => (int) $c->progress_pct,
                'certificates_count' => $certs,
                'active_minutes' => (int) round($usageSeconds / 60),
            ];
        })->values();

        $participants = User::whereHas('roleModel', fn ($q) => $q->where('clave', 'participante'))
            ->get(['id', 'genero', 'fecha_nacimiento', 'ciudad']);

        $genderStats = $participants->groupBy(fn ($u) => User::formatoGeneroApi($u->attributes['genero'] ?? null) ?: 'No especificado')
            ->map->count();

        $ageRanges = [
            '18-29 años (Jóvenes Adultos)' => 0,
            '30-49 años (Adultos)' => 0,
            '50+ años (Adultos Mayores)' => 0,
            'Sin dato' => 0,
        ];
        foreach ($participants as $p) {
            if (!$p->fecha_nacimiento) {
                $ageRanges['Sin dato']++;
                continue;
            }
            $age = $p->fecha_nacimiento->age;
            if ($age < 30) {
                $ageRanges['18-29 años (Jóvenes Adultos)']++;
            } elseif ($age < 50) {
                $ageRanges['30-49 años (Adultos)']++;
            } else {
                $ageRanges['50+ años (Adultos Mayores)']++;
            }
        }

        $profiles = EntrepreneurProfile::get();
        $sectorBreakdown = $profiles->groupBy('rubro')->map->count();
        $stageBreakdown = $profiles->groupBy('etapa')->map->count();
        $totalJobsGenerated = (int) $profiles->sum('empleados');

        $topPages = PageVisit::orderByDesc('total')->take(8)->get();
        $dailyVisits = DB::table('visitas_detalle')
            ->selectRaw("TO_CHAR(visitado_en, 'YYYY-MM-DD') as day, COUNT(*) as hits")
            ->groupBy('day')
            ->orderBy('day')
            ->limit(14)
            ->get();

        $totalAttempts = EvaluationAttempt::count();
        $passedAttempts = $totalAttempts > 0 ? EvaluationAttempt::where('aprobado', true)->count() : 0;
        $totalSeconds = (int) DB::table('v_tiempo_usuarios')->sum('total_segundos');

        $kpis = [
            'total_courses' => Course::count(),
            'published_courses' => Course::where('estado', 'publicado')->count(),
            'total_participants' => $participants->count(),
            'total_enrollments' => Enrollment::whereIn('estado', ['activa', 'completada'])->count(),
            'total_attendances' => CourseAttendance::whereIn('estado', ['presente', 'tardanza', 'justificado'])->count(),
            'total_certificates' => Certificate::where('estado', 'valido')->count(),
            'evaluation_pass_rate' => $totalAttempts > 0 ? round(($passedAttempts / $totalAttempts) * 100, 1) : 0,
            'fair_projects_count' => FairParticipation::count(),
            'partner_organizations_count' => SocialOrganization::where('estado', 'activo')->count(),
            'entrepreneurs_registered' => $profiles->count(),
            'jobs_supported' => $totalJobsGenerated,
            'total_platform_minutes' => (int) round($totalSeconds / 60),
            'total_page_views' => (int) PageVisit::sum('total'),
        ];

        return response()->json([
            'ok' => true,
            'kpis' => $kpis,
            'course_reports' => $courseReportRows,
            'demographics' => [
                'by_gender' => $genderStats,
                'by_age_range' => $ageRanges,
            ],
            'social_impact' => [
                'by_sector' => $sectorBreakdown,
                'by_stage' => $stageBreakdown,
                'verified_profiles' => $profiles->whereNotNull('verificado_en')->count(),
                'jobs_supported' => $totalJobsGenerated,
            ],
            'web_traffic' => [
                'top_pages' => $topPages,
                'daily_visits' => $dailyVisits,
            ],
        ]);
    }

    /**
     * Exportación CSV real de reportes de cursos, asistencia y certificados (CU8).
     */
    public function exportReportCsv(Request $request): StreamedResponse
    {
        $data = $this->dashboardMetrics($request)->getData(true);
        $rows = $data['course_reports'] ?? [];

        AuditLog::record('resource_access', 'reportes_csv', 'Exportación de reporte estadístico oficial en CSV');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'ID',
                'Curso',
                'Área / Categoría',
                'Modalidad',
                'Inscritos',
                'Cupo Máximo',
                '% Ocupación',
                'Asistencias Registradas',
                '% Asistencia',
                '% Avance Fases',
                'Certificados Emitidos',
                'Tiempo Uso Aula (Min)',
            ], ';');

            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $r['title'],
                    $r['category'],
                    $r['modality'],
                    $r['enrollments_count'],
                    $r['capacity'],
                    $r['occupancy_pct'] . '%',
                    $r['attendance_count'],
                    $r['attendance_rate_pct'] . '%',
                    $r['progress_pct'] . '%',
                    $r['certificates_count'],
                    $r['active_minutes'],
                ], ';');
            }
            fclose($out);
        }, 'reporte_ejecutivo_feder_' . date('Ymd_His') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
