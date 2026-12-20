<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\MenuItem;
use App\Models\PageVisit;
use App\Models\PageVisitLog;
use App\Models\Setting;
use App\Models\SocialOrganization;
use App\Models\UsageSession;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PortalApiController extends Controller
{
    /**
     * Inicializa el estado global de la SPA: menú dinámico desde BD según RBAC,
     * ajustes editables de sede, usuario autenticado y contador persistente de visitas.
     */
    public function bootstrap(Request $request): JsonResponse
    {
        $path = $this->normalizePath((string) $request->input('path', '/'));
        $title = trim((string) $request->input('title', 'Inicio · FEDER')) ?: 'FEDER';

        $visitData = $this->registerVisit($request, $path, $title);

        $user = $request->user();
        $permissions = $user ? $user->permissionSlugs() : [];

        // Menú dinámico por permisos RBAC solo para usuarios autenticados (cacheado con invalidación inmediata al editar)
        $menus = collect();
        if ($user) {
            $allMenus = Cache::remember('bootstrap_menus_active', 60, fn () => MenuItem::with('permission:id,clave')
                ->where('activo', true)
                ->where('ruta', '!=', '/')
                ->orderBy('orden')
                ->orderBy('id')
                ->get()
            );

            $menus = $allMenus->filter(function (MenuItem $item) use ($user, $permissions) {
                if ($user->isAdmin()) {
                    return true;
                }
                if (empty($item->permission_slug)) {
                    return true;
                }
                return in_array($item->permission_slug, $permissions, true);
            })->values();
        }

        $settingsMap = Cache::remember('bootstrap_settings_map', 60, fn () => Setting::mapaCompleto());
        $categories = Cache::remember('bootstrap_categories_active', 60, fn () => Category::where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'slug', 'icono', 'descripcion']));
        $periods = Cache::remember('bootstrap_periods_all', 60, fn () => AcademicPeriod::orderByDesc('activo')->orderByDesc('fecha_inicio')->get());

        return response()->json([
            'ok' => true,
            'user' => $user ? $this->serializeUser($user, $permissions) : null,
            'menus' => $menus,
            'settings' => $settingsMap,
            'categories' => $categories,
            'periods' => $periods,
            'visits' => $visitData,
        ]);
    }

    public static function forgetBootstrapCache(): void
    {
        Cache::forget('bootstrap_menus_active');
        Cache::forget('bootstrap_settings_map');
        Cache::forget('bootstrap_categories_active');
        Cache::forget('bootstrap_periods_all');
    }

    /**
     * Registra acceso a cualquier ruta de la SPA y devuelve el contador actualizado del Footer.
     */
    public function visit(Request $request): JsonResponse
    {
        $path = $this->normalizePath((string) $request->input('path', '/'));
        $title = trim((string) $request->input('title', 'FEDER')) ?: 'FEDER';

        return response()->json([
            'ok' => true,
            'visits' => $this->registerVisit($request, $path, $title),
        ]);
    }

    /**
     * Búsqueda global predictiva en el Header (INF513 Req 9).
     */
    public function globalSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([
                'ok' => true,
                'courses' => [],
                'classes' => [],
                'organizations' => [],
                'certificates' => [],
            ]);
        }

        $courses = Course::with('category:id,nombre,slug')
            ->where('estado', 'publicado')
            ->where(function ($b) use ($q) {
                $b->where('titulo', 'ilike', "%{$q}%")
                  ->orWhere('resumen', 'ilike', "%{$q}%")
                  ->orWhere('descripcion', 'ilike', "%{$q}%");
            })
            ->take(6)
            ->get(['id', 'categoria_id', 'titulo', 'slug', 'resumen', 'nivel', 'modalidad']);

        $classes = CourseClass::with('module.course:id,titulo,slug,estado')
            ->where(function ($b) use ($q) {
                $b->where('titulo', 'ilike', "%{$q}%")
                  ->orWhere('descripcion', 'ilike', "%{$q}%");
            })
            ->take(5)
            ->get(['id', 'modulo_id', 'titulo'])
            ->filter(fn ($c) => $c->module?->course?->estado === 'publicado')
            ->map(fn ($c) => [
                'id' => $c->id,
                'title' => $c->titulo,
                'phase_title' => $c->module?->titulo,
                'course_title' => $c->module?->course?->titulo,
                'course_slug' => $c->module?->course?->slug,
            ])
            ->values();

        $organizations = SocialOrganization::where('nombre', 'ilike', "%{$q}%")
            ->orWhere('municipio', 'ilike', "%{$q}%")
            ->take(4)
            ->get(['id', 'nombre', 'municipio', 'tipo']);

        $certificates = Certificate::with(['enrollment.user:id,nombres,apellidos', 'enrollment.course:id,titulo'])
            ->where('estado', 'valido')
            ->where('codigo_qr', 'ilike', "%{$q}%")
            ->take(3)
            ->get()
            ->map(fn ($cert) => [
                'verification_code' => $cert->codigo_qr,
                'participant' => $cert->enrollment?->user?->name,
                'course' => $cert->enrollment?->course?->titulo,
            ]);

        return response()->json([
            'ok' => true,
            'courses' => $courses,
            'classes' => $classes,
            'organizations' => $organizations,
            'certificates' => $certificates,
        ]);
    }

    /**
     * Registra pulsos reales de tiempo activo de uso en plataforma y curso (CU4 / requerimiento cliente).
     */
    public function heartbeat(Request $request): JsonResponse
    {
        $user = $request->user();
        $seconds = min(120, max(10, (int) $request->input('seconds', 30)));
        $courseId = $request->input('course_id') ? (int) $request->input('course_id') : null;
        $lastPath = $this->normalizePath((string) $request->input('path', '/'));
        $today = now()->format('Y-m-d');

        if ($courseId && !Course::where('id', $courseId)->exists()) {
            $courseId = null;
        }

        $session = DB::transaction(function () use ($user, $courseId, $today, $seconds, $lastPath) {
            $existing = UsageSession::where('usuario_id', $user->id)
                ->whereDate('fecha', $today)
                ->where(function ($q) use ($courseId) {
                    if ($courseId === null) {
                        $q->whereNull('curso_id');
                    } else {
                        $q->where('curso_id', $courseId);
                    }
                })
                ->lockForUpdate()
                ->first();

            if ($existing) {
                UsageSession::where('id', $existing->id)->increment('segundos', $seconds, [
                    'latidos' => DB::raw('latidos + 1'),
                    'ultima_ruta' => $lastPath,
                    'ultimo_latido' => now(),
                ]);
                return $existing->fresh();
            }

            try {
                return UsageSession::create([
                    'usuario_id' => $user->id,
                    'curso_id' => $courseId,
                    'fecha' => $today,
                    'segundos' => $seconds,
                    'latidos' => 1,
                    'ultima_ruta' => $lastPath,
                    'ultimo_latido' => now(),
                ]);
            } catch (UniqueConstraintViolationException $e) {
                $row = UsageSession::where('usuario_id', $user->id)
                    ->whereDate('fecha', $today)
                    ->where(function ($q) use ($courseId) {
                        $courseId === null ? $q->whereNull('curso_id') : $q->where('curso_id', $courseId);
                    })
                    ->lockForUpdate()
                    ->firstOrFail();

                UsageSession::where('id', $row->id)->increment('segundos', $seconds, [
                    'latidos' => DB::raw('latidos + 1'),
                    'ultima_ruta' => $lastPath,
                    'ultimo_latido' => now(),
                ]);
                return $row->fresh();
            }
        }, 3);

        $user->update(['ultimo_acceso' => now()]);

        return response()->json([
            'ok' => true,
            'session_seconds_today' => $session->seconds_spent,
            'total_active_seconds' => (int) $user->total_active_seconds,
        ]);
    }

    protected function registerVisit(Request $request, string $path, string $title): array
    {
        // Insertar en page_visit_logs dispara automáticamente el Trigger PostgreSQL trg_increment_page_visits
        PageVisitLog::create([
            'ruta' => $path,
            'titulo' => mb_substr($title, 0, 135),
            'usuario_id' => $request->user()?->id,
            'ip' => $request->ip(),
            'agente' => mb_substr((string) ($request->userAgent() ?? ''), 0, 250),
            'visitado_en' => now(),
        ]);

        $pageRow = PageVisit::where('ruta', $path)->first();
        $totalHits = (int) PageVisit::sum('total');

        return [
            'page_path' => $path,
            'page_hits' => (int) ($pageRow?->total ?? 1),
            'total_hits' => max(1, $totalHits),
        ];
    }

    protected function normalizePath(string $rawPath): string
    {
        $clean = '/' . trim(parse_url($rawPath, PHP_URL_PATH) ?: '/', '/');
        if ($clean === '//') {
            $clean = '/';
        }
        return mb_substr($clean, 0, 175);
    }

    public static function serializeUser($user, ?array $permissions = null): array
    {
        $perms = $permissions ?? $user->permissionSlugs();
        $theme = $user->preferred_theme ?: 'adultos';
        if ($theme === 'ninos') {
            $theme = 'adultos';
        } elseif ($theme === 'ejecutivo') {
            $theme = 'jovenes';
        }
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->normalizedRole(),
            'role_id' => $user->role_id,
            'id_document' => $user->id_document,
            'phone' => $user->phone,
            'birth_date' => $user->birth_date?->format('Y-m-d'),
            'city' => $user->city,
            'education_level' => $user->education_level,
            'gender' => $user->gender,
            'profile_picture' => $user->profile_picture,
            'initials' => $user->initials,
            'is_active' => (bool) $user->is_active,
            'total_active_seconds' => (int) ($user->total_active_seconds ?? 0),
            'preferred_theme' => $theme,
            'preferred_color_mode' => $user->preferred_color_mode ?: 'auto',
            'font_scale' => (float) ($user->font_scale ?: 1.0),
            'high_contrast' => (bool) $user->high_contrast,
            'permissions' => $perms,
        ];
    }
}
