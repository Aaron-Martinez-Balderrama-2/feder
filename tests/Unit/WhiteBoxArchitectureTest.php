<?php

namespace Tests\Unit;

use App\Http\Middleware\SanitizeInputMiddleware;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\CourseModule;
use App\Models\CoursePrerequisite;
use App\Models\Enrollment;
use App\Models\ForumReply;
use App\Models\ForumThread;
use App\Models\PageVisit;
use App\Models\PageVisitLog;
use App\Models\UsageSession;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhiteBoxArchitectureTest extends TestCase
{
    /**
     * Caja Blanca 1: Verificación interna de sanitización contra XSS, scripts e inyección de atributos.
     */
    public function test_whitebox_input_sanitizer_strips_malicious_payloads_and_preserves_safe_fields(): void
    {
        $middleware = new SanitizeInputMiddleware();
        $req = Request::create('/api/test', 'POST', [
            'title' => "  Curso <script>alert('xss')</script> Real  ",
            'body' => 'Hola <img src=x onerror="stealCookie()"> javascript:evil() mundo',
            'nested' => [
                'note' => "<iframe src='http://malicious.site'></iframe>Texto limpio\0",
            ],
            'password' => 'Clave<script>123</script>!',
        ]);

        $response = $middleware->handle($req, fn ($r) => response()->json($r->all()));
        $cleaned = json_decode($response->getContent(), true);

        $this->assertEquals('Curso  Real', $cleaned['title']);
        $this->assertStringNotContainsString('<script>', $cleaned['title']);
        $this->assertStringNotContainsString('onerror=', $cleaned['body']);
        $this->assertStringNotContainsString('javascript:', $cleaned['body']);
        $this->assertEquals('Texto limpio', $cleaned['nested']['note']);
        // El campo password no debe corromperse
        $this->assertEquals('Clave<script>123</script>!', $cleaned['password']);
        $this->assertEquals('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    /**
     * Caja Blanca 2: Verificación directa de los 4 Triggers PL/pgSQL en PostgreSQL.
     */
    public function test_whitebox_postgresql_triggers_execute_atomically(): void
    {
        DB::beginTransaction();
        try {
            $user = User::where('correo', 'estudiante@feder.edu.bo')->firstOrFail();
            $course = Course::firstOrFail();
            $module = $course->modules()->firstOrFail();

            // Trigger 1: trg_contar_visitas
            $testPath = '/ruta-prueba-trigger-' . Str::lower(Str::random(6));
            PageVisitLog::create(['ruta' => $testPath, 'titulo' => 'Test Trigger', 'ip' => '127.0.0.1']);
            PageVisitLog::create(['ruta' => $testPath, 'titulo' => 'Test Trigger', 'ip' => '127.0.0.1']);

            $visitCounter = PageVisit::where('ruta', $testPath)->first();
            $this->assertNotNull($visitCounter);
            $this->assertEquals(2, $visitCounter->total);

            // Vista v_tiempo_usuarios + UNIQUE NULLS NOT DISTINCT en sesiones_uso
            $beforeSecs = (int) $user->total_active_seconds;
            UsageSession::create([
                'usuario_id' => $user->id,
                'curso_id' => null,
                'fecha' => '2025-01-01',
                'segundos' => 180,
                'latidos' => 6,
            ]);
            $this->assertEquals($beforeSecs + 180, (int) $user->total_active_seconds);

            // Trigger 2: trg_contar_respuestas
            $thread = ForumThread::create([
                'modulo_id' => $module->id,
                'usuario_id' => $user->id,
                'titulo' => 'Pregunta Trigger',
                'cuerpo' => 'Contenido de prueba',
            ]);
            $this->assertEquals(0, (int) $thread->fresh()->total_respuestas);

            $reply = ForumReply::create([
                'hilo_id' => $thread->id,
                'usuario_id' => $user->id,
                'cuerpo' => 'Respuesta automática',
            ]);
            $this->assertEquals(1, (int) $thread->fresh()->total_respuestas);

            $reply->delete();
            $this->assertEquals(0, (int) $thread->fresh()->total_respuestas);

            // Trigger 3: trg_validar_cupo_curso (bloquea sobrecupo incluso por INSERT directo)
            $cat = Category::firstOrFail();
            $small = Course::create([
                'categoria_id' => $cat->id,
                'titulo' => 'Curso Cupo 1 Trigger',
                'slug' => 'trg-cupo-' . Str::lower(Str::random(5)),
                'resumen' => 'R',
                'descripcion' => 'D',
                'objetivo' => 'O',
                'cupo_minimo' => 1,
                'cupo_maximo' => 1,
                'fecha_inicio' => now()->format('Y-m-d'),
                'fecha_fin' => now()->addDays(10)->format('Y-m-d'),
                'estado' => 'publicado',
            ]);
            $uExtra = User::where('correo', 'emprendedor@feder.edu.bo')->firstOrFail();
            Enrollment::create(['usuario_id' => $user->id, 'curso_id' => $small->id, 'estado' => 'activa']);
            $blockedByTrigger = false;
            try {
                DB::table('inscripciones')->insert([
                    'usuario_id' => $uExtra->id,
                    'curso_id' => $small->id,
                    'estado' => 'activa',
                ]);
            } catch (\Throwable) {
                $blockedByTrigger = true;
            }
            $this->assertTrue($blockedByTrigger, 'El trigger trg_validar_cupo_curso debe bloquear sobrecupo.');
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Caja Blanca 3: Ramas internas de EnrollmentService (Prerrequisito bloqueante, Cupos ACID y Corte 50%).
     */
    public function test_whitebox_enrollment_service_branches_prerequisites_capacity_and_cutoff(): void
    {
        DB::beginTransaction();
        try {
            $service = app(EnrollmentService::class);
            $cat = Category::firstOrFail();

            $u1 = User::create([
                'name' => 'WB Participante 1',
                'email' => 'wb1_' . Str::random(5) . '@test.bo',
                'password' => 'password123',
                'role' => 'participant',
                'is_active' => true,
            ]);
            $u2 = User::create([
                'name' => 'WB Participante 2',
                'email' => 'wb2_' . Str::random(5) . '@test.bo',
                'password' => 'password123',
                'role' => 'participant',
                'is_active' => true,
            ]);

            $baseCourse = Course::create([
                'category_id' => $cat->id,
                'title' => 'Curso Base Prerrequisito',
                'slug' => 'wb-base-' . Str::lower(Str::random(5)),
                'hook' => 'Base',
                'description' => 'Desc',
                'outcome' => 'Out',
                'capacity' => 10,
                'price' => 0,
                'start_date' => now()->format('Y-m-d'),
                'end_date' => now()->addDays(10)->format('Y-m-d'),
                'status' => 'published',
            ]);

            $targetCourse = Course::create([
                'category_id' => $cat->id,
                'title' => 'Curso Con Cupo 1 y Prerrequisito',
                'slug' => 'wb-target-' . Str::lower(Str::random(5)),
                'hook' => 'Target',
                'description' => 'Desc',
                'outcome' => 'Out',
                'capacity' => 1,
                'price' => 100,
                'installments_allowed' => 2,
                'start_date' => now()->format('Y-m-d'),
                'end_date' => now()->addDays(10)->format('Y-m-d'),
                'status' => 'published',
            ]);

            CoursePrerequisite::create([
                'course_id' => $targetCourse->id,
                'prerequisite_course_id' => $baseCourse->id,
                'is_mandatory' => true,
            ]);

            // Rama A: Bloqueado por prerrequisito no aprobado
            $resBlocked = $service->enroll($u1->id, $targetCourse->id);
            $this->assertFalse($resBlocked['ok']);
            $this->assertEquals('prerequisite_missing', $resBlocked['code']);

            // Aprobar curso base para ambos usuarios
            Enrollment::create(['user_id' => $u1->id, 'course_id' => $baseCourse->id, 'status' => 'completed']);
            Enrollment::create(['user_id' => $u2->id, 'course_id' => $baseCourse->id, 'status' => 'completed']);

            // Rama B: Inscripción gratuita exitosa (sin pagos)
            $resOk = $service->enroll($u1->id, $targetCourse->id);
            $this->assertTrue($resOk['ok']);
            $this->assertEquals('enrolled', $resOk['code']);

            // Rama C: Usuario ya inscrito recibe 'already' aunque el cupo esté lleno
            $resAlready = $service->enroll($u1->id, $targetCourse->id);
            $this->assertTrue($resAlready['ok']);
            $this->assertEquals('already', $resAlready['code']);

            // Rama D: Segundo usuario bloqueado por cupo lleno (capacity = 1)
            $resFull = $service->enroll($u2->id, $targetCourse->id);
            $this->assertFalse($resFull['ok']);
            $this->assertEquals('full', $resFull['code']);

            // Rama E: Corte por avance >= 50% (calculado desde v_progreso_cursos)
            $targetCourse->update(['cupo_maximo' => 5]);
            $mod = CourseModule::create(['curso_id' => $targetCourse->id, 'titulo' => 'Fase 1', 'orden' => 1]);
            CourseClass::create(['modulo_id' => $mod->id, 'titulo' => 'C1', 'orden' => 1, 'completada' => true]);
            CourseClass::create(['modulo_id' => $mod->id, 'titulo' => 'C2', 'orden' => 2, 'completada' => false]);
            $resCutoff = $service->enroll($u2->id, $targetCourse->id);
            $this->assertFalse($resCutoff['ok']);
            $this->assertEquals('cutoff_reached', $resCutoff['code']);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Caja Blanca 4: Auditoría estática de higiene de código (Cero archivos muertos Vue, cero carpeta BORRAR).
     */
    public function test_whitebox_zero_dead_files_and_production_bundle_integrity(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('BORRAR'));
        $this->assertFileDoesNotExist(resource_path('js/app.js'));
        $this->assertFileDoesNotExist(resource_path('js/bootstrap.js'));
        $this->assertFileExists(public_path('favicon.png'));
        $this->assertFileExists(public_path('build/manifest.json'));

        // Ningún archivo .vue residual
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('js')));
        $vueFiles = [];
        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'vue') {
                $vueFiles[] = $file->getPathname();
            }
        }
        $this->assertEmpty($vueFiles, 'Se encontraron archivos .vue muertos: ' . implode(', ', $vueFiles));

        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $this->assertArrayHasKey('resources/js/app.jsx', $manifest);
        $this->assertArrayHasKey('resources/css/app.css', $manifest);
    }
}
