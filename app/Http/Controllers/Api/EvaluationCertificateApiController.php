<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EvaluationAttempt;
use App\Models\EvaluationQuestion;
use App\Models\FairParticipation;
use App\Models\ModuleEvaluation;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EvaluationCertificateApiController extends Controller
{
    // =========================================================================
    // CU5: GESTIÓN DE EVALUAR MÓDULOS Y PROCESAR CALIFICACIÓN AUTOMÁTICA
    // =========================================================================
    public function storeEvaluation(Request $request, Course $course): JsonResponse
    {
        CurriculumApiController::authorizeCourseOperation($request->user(), $course);

        $validated = $request->validate([
            'module_id' => ['required', 'integer', 'exists:modulos,id'],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'instructions' => ['nullable', 'string', 'max:1500'],
            'passing_score' => ['required', 'numeric', 'min:10', 'max:100'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.question_text' => ['required', 'string', 'min:4'],
            'questions.*.question_type' => ['required', 'string', 'in:multiple_choice,true_false'],
            'questions.*.options' => ['required', 'array', 'min:2'],
            'questions.*.correct_option' => ['required', 'string', 'max:40'],
            'questions.*.points' => ['required', 'numeric', 'min:1', 'max:100'],
            'questions.*.explanation' => ['nullable', 'string', 'max:1000'],
        ]);

        return DB::transaction(function () use ($course, $validated) {
            $eval = ModuleEvaluation::create([
                'course_id' => $course->id,
                'module_id' => $validated['module_id'],
                'title' => $validated['title'],
                'instructions' => $validated['instructions'] ?? null,
                'passing_score' => $validated['passing_score'],
                'max_attempts' => $validated['max_attempts'],
                'is_published' => true,
            ]);

            foreach ($validated['questions'] as $idx => $qData) {
                EvaluationQuestion::create([
                    'evaluation_id' => $eval->id,
                    'question_text' => $qData['question_text'],
                    'question_type' => $qData['question_type'],
                    'options' => $qData['options'],
                    'correct_option' => $qData['correct_option'],
                    'points' => $qData['points'],
                    'explanation' => $qData['explanation'] ?? null,
                    'position' => $idx + 1,
                ]);
            }

            AuditLog::record('create', 'module_evaluations', "Evaluación creada en curso #{$course->id}: {$eval->title}");

            return response()->json([
                'ok' => true,
                'evaluation' => $eval->load('questions.optionRecords'),
                'message' => 'Evaluación de módulo creada con calificación automática habilitada.',
            ], 201);
        });
    }

    public function updateEvaluation(Request $request, ModuleEvaluation $evaluation): JsonResponse
    {
        CurriculumApiController::authorizeCourseOperation($request->user(), $evaluation->course);

        $validated = $request->validate([
            'module_id' => ['required', 'integer', 'exists:modulos,id'],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'instructions' => ['nullable', 'string', 'max:1500'],
            'passing_score' => ['required', 'numeric', 'min:10', 'max:100'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:20'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.question_text' => ['required', 'string', 'min:4'],
            'questions.*.question_type' => ['required', 'string', 'in:multiple_choice,true_false'],
            'questions.*.options' => ['required', 'array', 'min:2'],
            'questions.*.correct_option' => ['required', 'string', 'max:40'],
            'questions.*.points' => ['required', 'numeric', 'min:1', 'max:100'],
            'questions.*.explanation' => ['nullable', 'string', 'max:1000'],
        ]);

        return DB::transaction(function () use ($evaluation, $validated) {
            $evaluation->update([
                'module_id' => $validated['module_id'],
                'title' => $validated['title'],
                'instructions' => $validated['instructions'] ?? null,
                'passing_score' => $validated['passing_score'],
                'max_attempts' => $validated['max_attempts'],
            ]);

            $evaluation->questions()->delete();
            foreach ($validated['questions'] as $idx => $qData) {
                EvaluationQuestion::create([
                    'evaluation_id' => $evaluation->id,
                    'question_text' => $qData['question_text'],
                    'question_type' => $qData['question_type'],
                    'options' => $qData['options'],
                    'correct_option' => $qData['correct_option'],
                    'points' => $qData['points'],
                    'explanation' => $qData['explanation'] ?? null,
                    'position' => $idx + 1,
                ]);
            }

            AuditLog::record('update', 'module_evaluations', "Evaluación actualizada #{$evaluation->id}: {$evaluation->title}");

            return response()->json([
                'ok' => true,
                'evaluation' => $evaluation->load('questions.optionRecords'),
                'message' => 'Evaluación y preguntas actualizadas correctamente.',
            ]);
        });
    }

    public function destroyEvaluation(Request $request, ModuleEvaluation $evaluation): JsonResponse
    {
        CurriculumApiController::authorizeCourseOperation($request->user(), $evaluation->course);
        $title = $evaluation->title;
        $evaluation->delete();

        AuditLog::record('delete', 'module_evaluations', "Evaluación eliminada: {$title}");

        return response()->json([
            'ok' => true,
            'message' => "Evaluación «{$title}» eliminada.",
        ]);
    }

    /**
     * Procesa respuestas del participante y califica de forma 100% automática e inmediata (CU5).
     */
    public function submitAttempt(Request $request, ModuleEvaluation $evaluation): JsonResponse
    {
        $user = $request->user();
        $course = $evaluation->course;

        $enrolled = Enrollment::where('usuario_id', $user->id)
            ->where('curso_id', $course->id)
            ->whereIn('estado', ['activa', 'completada'])
            ->exists();

        if (!$enrolled && !$user->isAdmin() && !$user->isInstructor()) {
            return response()->json([
                'ok' => false,
                'message' => 'Debes estar inscrito en el curso para rendir esta evaluación.',
            ], 403);
        }

        if (!$user->isAdmin() && !$user->isDirector() && !($user->isInstructor() && (int) $course->instructor_id === (int) $user->id)) {
            $accessState = ClassroomApiController::resolveModuleAccess($course, $user->id, false);
            if ($evaluation->module_id && !in_array((int) $evaluation->module_id, $accessState['unlocked_ids'], true)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Esta evaluación corresponde a una fase bloqueada. Completa y aprueba la fase anterior primero.',
                ], 403);
            }
        }

        $validated = $request->validate([
            'answers' => ['required', 'array'],
        ]);

        $questions = $evaluation->questions()->with('optionRecords')->orderBy('orden')->get();
        $earnedPoints = 0.0;
        $maxPoints = 0.0;
        $feedback = [];

        foreach ($questions as $q) {
            $maxPoints += (float) $q->points;
            $given = (string) ($validated['answers'][$q->id] ?? $validated['answers'][(string) $q->id] ?? '');
            $isCorrect = trim($given) !== '' && mb_strtoupper(trim($given)) === mb_strtoupper(trim($q->correct_option));

            if ($isCorrect) {
                $earnedPoints += (float) $q->points;
            }

            $feedback[] = [
                'question_id' => $q->id,
                'given_option' => $given,
                'correct_option' => $q->correct_option,
                'is_correct' => $isCorrect,
                'explanation' => $q->explanation,
            ];
        }

        $percentage = $maxPoints > 0 ? round(($earnedPoints / $maxPoints) * 100, 2) : 0.0;
        $passed = $percentage >= (float) $evaluation->passing_score;

        // Transacción por usuario (bloquea matrícula) para evitar carrera TOCTOU en max_intentos
        $attempt = DB::transaction(function () use ($user, $course, $evaluation, $validated, $earnedPoints, $maxPoints, $passed) {
            $lockedEnrollment = Enrollment::where('usuario_id', $user->id)
                ->where('curso_id', $course->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedEnrollment) {
                $lockedEnrollment = Enrollment::create([
                    'usuario_id' => $user->id,
                    'curso_id' => $course->id,
                    'estado' => 'activa',
                    'inscrito_en' => now(),
                ]);
            }

            $previousCount = EvaluationAttempt::where('evaluacion_id', $evaluation->id)
                ->where('inscripcion_id', $lockedEnrollment->id)
                ->count();

            if ($previousCount >= (int) $evaluation->max_intentos) {
                return null;
            }

            return EvaluationAttempt::create([
                'evaluacion_id' => $evaluation->id,
                'inscripcion_id' => $lockedEnrollment->id,
                'answers' => $validated['answers'],
                'puntaje' => round($earnedPoints, 2),
                'puntaje_max' => max(1, round($maxPoints, 2)),
                'aprobado' => $passed,
                'enviado_en' => now(),
            ]);
        }, 3);

        if (!$attempt) {
            return response()->json([
                'ok' => false,
                'message' => "Ya alcanzaste el límite máximo de {$evaluation->max_attempts} intentos permitidos para esta evaluación.",
            ], 422);
        }

        AuditLog::record(
            'create',
            'evaluation_attempts',
            "Evaluación #{$evaluation->id} rendida: {$percentage}% (" . ($passed ? 'Aprobado' : 'Reprobado') . ")",
            $user->id
        );

        return response()->json([
            'ok' => true,
            'attempt' => $attempt,
            'feedback' => $feedback,
            'message' => $passed
                ? "¡Felicidades! Aprobaste la evaluación con {$percentage}%."
                : "Obtuviste {$percentage}%. La nota mínima de aprobación es {$evaluation->passing_score}%. Revisa la retroalimentación e inténtalo de nuevo.",
        ]);
    }

    // =========================================================================
    // CU5: PARTICIPACIÓN EN FERIA EMPRESARIAL
    // =========================================================================
    public function saveFairParticipation(Request $request, Course $course): JsonResponse
    {
        $user = $request->user();
        $enrollment = Enrollment::where('usuario_id', $user->id)
            ->where('curso_id', $course->id)
            ->whereIn('estado', ['activa', 'completada'])
            ->first();

        if (!$enrollment && !$user->isAdmin() && !$user->isInstructor()) {
            return response()->json([
                'ok' => false,
                'message' => 'Debes pertenecer al curso para postular tu emprendimiento a la Feria.',
            ], 403);
        }

        if (!$enrollment) {
            $enrollment = Enrollment::create([
                'usuario_id' => $user->id,
                'curso_id' => $course->id,
                'estado' => 'activa',
                'inscrito_en' => now(),
            ]);
        }

        $validated = $request->validate([
            'project_title' => ['required', 'string', 'min:3', 'max:160'],
            'fair_location' => ['nullable', 'string', 'max:150'],
        ]);

        $fair = FairParticipation::updateOrCreate(
            ['inscripcion_id' => $enrollment->id],
            [
                'proyecto' => $validated['project_title'],
                'lugar' => $validated['fair_location'] ?? 'Feria Empresarial Productiva FEDER',
                'fecha' => $course->fecha_fin?->format('Y-m-d') ?? now()->addDays(10)->format('Y-m-d'),
            ]
        );

        return response()->json([
            'ok' => true,
            'fair' => $fair,
            'message' => '¡Tu emprendimiento quedó inscrito para la Feria Productiva del curso!',
        ]);
    }

    public function evaluateFairParticipation(Request $request, Course $course): JsonResponse
    {
        CurriculumApiController::authorizeCourseOperation($request->user(), $course);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:usuarios,id'],
            'project_title' => ['required', 'string', 'max:160'],
            'stand_code' => ['nullable', 'string', 'max:30'],
            'rubric_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'participation_status' => ['required', 'string', 'in:registrado,participo,destacado,pendiente'],
            'evaluator_feedback' => ['nullable', 'string', 'max:1000'],
        ]);

        $enrollment = Enrollment::firstOrCreate(
            ['curso_id' => $course->id, 'usuario_id' => $validated['user_id']],
            ['estado' => 'activa', 'inscrito_en' => now()]
        );

        $fair = FairParticipation::updateOrCreate(
            ['inscripcion_id' => $enrollment->id],
            [
                'proyecto' => $validated['project_title'],
                'stand' => $validated['stand_code'] ?? null,
                'fecha' => now()->format('Y-m-d'),
                'puntaje' => $validated['rubric_score'],
                'estado' => $validated['participation_status'],
                'observaciones' => $validated['evaluator_feedback'] ?? null,
                'evaluado_por' => $request->user()->id,
            ]
        );

        AuditLog::record('update', 'ferias', "Calificación de Feria en curso #{$course->id} para usuario #{$validated['user_id']}: {$validated['rubric_score']} pts");

        return response()->json([
            'ok' => true,
            'fair' => $fair->load(['enrollment', 'user:usuarios.id,usuarios.nombres,usuarios.apellidos,usuarios.correo']),
            'message' => 'Evaluación de participación en Feria guardada correctamente.',
        ]);
    }

    // =========================================================================
    // CU6: CERTIFICADOS DIGITALES, SUBIDA DE IMPRIMIBLES E INSPECCIÓN PÚBLICA QR
    // =========================================================================
    public function issueOrUploadCertificate(Request $request, Course $course): JsonResponse
    {
        CurriculumApiController::authorizeCourseOperation($request->user(), $course);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:usuarios,id'],
            'final_grade' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'attendance_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            'hours_completed' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'printable_file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        $enrollment = Enrollment::firstOrCreate(
            ['curso_id' => $course->id, 'usuario_id' => $validated['user_id']],
            ['estado' => 'completada', 'inscrito_en' => now(), 'completado_en' => now()]
        );

        if ($enrollment->estado !== 'completada') {
            $enrollment->update([
                'estado' => 'completada',
                'completado_en' => now(),
            ]);
        }

        $existing = Certificate::where('inscripcion_id', $enrollment->id)->first();

        $customFilePath = $existing?->custom_file_path;
        if ($request->hasFile('printable_file')) {
            $file = $request->file('printable_file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $dir = public_path('uploads/certificates');
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $fname = 'cert_' . $course->id . '_' . $validated['user_id'] . '_' . time() . '_' . Str::lower(Str::random(4)) . '.' . $ext;
            $file->move($dir, $fname);
            if ($customFilePath && file_exists(public_path($customFilePath))) {
                @unlink(public_path($customFilePath));
            }
            $customFilePath = 'uploads/certificates/' . $fname;
        }

        $code = $existing?->verification_code ?: ('FEDER-' . date('Y') . '-' . strtoupper(Str::random(6)));

        $cert = Certificate::updateOrCreate(
            ['inscripcion_id' => $enrollment->id],
            [
                'codigo_qr' => $code,
                'emitido_por' => $request->user()->id,
                'nota_final' => $validated['final_grade'] ?? $existing?->nota_final ?? 85.0,
                'asistencia_pct' => $validated['attendance_pct'] ?? $existing?->asistencia_pct ?? 100,
                'horas' => $validated['hours_completed'] ?? $course->horas ?? 60,
                'archivo' => $customFilePath,
                'estado' => 'valido',
                'emitido_en' => $existing?->emitido_en ?? now(),
            ]
        );

        AuditLog::record('certificate_issue', 'certificados', "Emisión/subida de certificado {$cert->codigo_qr} en curso #{$course->id}");

        return response()->json([
            'ok' => true,
            'certificate' => $cert->load(['enrollment', 'user:usuarios.id,usuarios.nombres,usuarios.apellidos,usuarios.correo,usuarios.ci', 'course:cursos.id,cursos.titulo,cursos.horas', 'issuer:id,nombres,apellidos']),
            'message' => '¡Certificado emitido y habilitado para descarga e impresión del participante!',
        ]);
    }

    public function indexCertificates(Request $request): JsonResponse
    {
        $user = $request->user();
        $search = trim((string) $request->input('search', ''));
        $courseId = $request->input('course_id');
        $status = trim((string) $request->input('status', ''));

        $query = Certificate::with([
            'enrollment',
            'user:usuarios.id,usuarios.nombres,usuarios.apellidos,usuarios.correo,usuarios.ci',
            'course:cursos.id,cursos.titulo,cursos.slug,cursos.horas,cursos.instructor_id',
            'issuer:id,nombres,apellidos',
        ]);

        if ($user->isInstructor() && !$user->isAdmin() && !$user->isDirector()) {
            $query->whereHas('enrollment.course', fn ($c) => $c->where('instructor_id', $user->id));
        }

        if ($courseId) {
            $query->whereHas('enrollment', fn ($e) => $e->where('curso_id', (int) $courseId));
        }

        if ($status !== '') {
            $estadoBd = match ($status) {
                'valid' => 'valido',
                'revoked' => 'revocado',
                default => $status,
            };
            $query->where('estado', $estadoBd);
        }

        if ($search !== '') {
            $query->where(function ($b) use ($search) {
                $b->where('codigo_qr', 'ilike', "%{$search}%")
                  ->orWhereHas('enrollment.user', fn ($u) => $u->where('nombres', 'ilike', "%{$search}%")->orWhere('apellidos', 'ilike', "%{$search}%")->orWhere('ci', 'ilike', "%{$search}%"))
                  ->orWhereHas('enrollment.course', fn ($c) => $c->where('titulo', 'ilike', "%{$search}%"));
            });
        }

        $coursesQuery = Course::orderBy('titulo');
        if ($user->isInstructor() && !$user->isAdmin() && !$user->isDirector()) {
            $coursesQuery->where('instructor_id', $user->id);
        }

        return response()->json([
            'ok' => true,
            'certificates' => $query->orderByDesc('id')->paginate(10)->withQueryString(),
            'courses' => $coursesQuery->get(['id', 'titulo', 'horas']),
            'participants' => \App\Models\User::with('roleModel:id,clave')->where('activo', true)->orderBy('nombres')->get(['id', 'nombres', 'apellidos', 'correo', 'ci', 'rol_id']),
            'settings' => Setting::mapaCompleto(),
        ]);
    }

    public function updateCertificate(Request $request, Certificate $certificate): JsonResponse
    {
        CurriculumApiController::authorizeCourseOperation($request->user(), $certificate->course);

        $validated = $request->validate([
            'course_id' => ['nullable', 'integer', 'exists:cursos,id'],
            'user_id' => ['nullable', 'integer', 'exists:usuarios,id'],
            'verification_code' => ['nullable', 'string', 'min:4', 'max:60'],
            'final_grade' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'attendance_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            'hours_completed' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'status' => ['nullable', 'string', 'in:valid,revoked'],
            'issued_at' => ['nullable', 'date'],
            'remove_file' => ['nullable', 'boolean'],
            'printable_file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        if (!empty($validated['verification_code'])) {
            $cleanCode = strtoupper(trim($validated['verification_code']));
            $exists = Certificate::whereRaw('UPPER(codigo_qr) = ?', [$cleanCode])
                ->where('id', '!=', $certificate->id)
                ->exists();
            if ($exists) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Ese código QR ya está asignado a otro certificado.',
                ], 422);
            }
            $certificate->verification_code = $cleanCode;
        }

        if (!empty($validated['course_id']) || !empty($validated['user_id'])) {
            $newCourseId = (int) ($validated['course_id'] ?? $certificate->course_id);
            $newUserId = (int) ($validated['user_id'] ?? $certificate->user_id);
            $newEnr = Enrollment::firstOrCreate(
                ['curso_id' => $newCourseId, 'usuario_id' => $newUserId],
                ['estado' => 'completada', 'inscrito_en' => now(), 'completado_en' => now()]
            );
            $certificate->inscripcion_id = $newEnr->id;
        }
        if (array_key_exists('final_grade', $validated) && $validated['final_grade'] !== null) {
            $certificate->final_grade = $validated['final_grade'];
        }
        if (array_key_exists('attendance_pct', $validated) && $validated['attendance_pct'] !== null) {
            $certificate->attendance_pct = $validated['attendance_pct'];
        }
        if (array_key_exists('hours_completed', $validated) && $validated['hours_completed'] !== null) {
            $certificate->hours_completed = $validated['hours_completed'];
        }
        if (!empty($validated['status'])) {
            $certificate->status = $validated['status'];
        }
        if (!empty($validated['issued_at'])) {
            $certificate->issued_at = $validated['issued_at'];
        }

        if ($request->boolean('remove_file')) {
            if ($certificate->custom_file_path && file_exists(public_path($certificate->custom_file_path))) {
                @unlink(public_path($certificate->custom_file_path));
            }
            $certificate->custom_file_path = null;
        }

        if ($request->hasFile('printable_file')) {
            $file = $request->file('printable_file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $dir = public_path('uploads/certificates');
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $oldPath = $certificate->custom_file_path;
            $fname = 'cert_' . $certificate->course_id . '_' . $certificate->user_id . '_' . time() . '_' . Str::lower(Str::random(4)) . '.' . $ext;
            $file->move($dir, $fname);
            if ($oldPath && file_exists(public_path($oldPath))) {
                @unlink(public_path($oldPath));
            }
            $certificate->custom_file_path = 'uploads/certificates/' . $fname;
        }

        $certificate->issued_by = $request->user()->id;
        $certificate->save();

        AuditLog::record('update', 'certificates', "Edición de certificado {$certificate->verification_code}");

        return response()->json([
            'ok' => true,
            'certificate' => $certificate->load(['enrollment', 'user:usuarios.id,usuarios.nombres,usuarios.apellidos,usuarios.correo,usuarios.ci', 'course:cursos.id,cursos.titulo,cursos.horas', 'issuer:id,nombres,apellidos']),
            'message' => 'Certificado actualizado correctamente.',
        ]);
    }

    public function destroyCertificate(Request $request, Certificate $certificate): JsonResponse
    {
        CurriculumApiController::authorizeCourseOperation($request->user(), $certificate->course);

        if ($certificate->custom_file_path && file_exists(public_path($certificate->custom_file_path))) {
            @unlink(public_path($certificate->custom_file_path));
        }

        $code = $certificate->verification_code;
        $certificate->delete();

        AuditLog::record('delete', 'certificates', "Eliminación de certificado {$code}");

        return response()->json([
            'ok' => true,
            'message' => "Certificado {$code} eliminado correctamente.",
        ]);
    }

    public function revokeCertificate(Request $request, Certificate $certificate): JsonResponse
    {
        CurriculumApiController::authorizeCourseOperation($request->user(), $certificate->course);
        $certificate->update(['status' => $certificate->status === 'valid' ? 'revoked' : 'valid']);

        AuditLog::record('update', 'certificates', "Cambio de estado de certificado {$certificate->verification_code} -> {$certificate->status}");

        return response()->json([
            'ok' => true,
            'certificate' => $certificate,
            'message' => $certificate->status === 'valid' ? 'Certificado reactivado.' : 'Certificado revocado.',
        ]);
    }

    /**
     * Inspección Pública de Certificados mediante Código QR o Cédula de Identidad (RF-05.1 + RF-05.3 + CU6).
     */
    public function verifyPublicQr(string $code): JsonResponse
    {
        $cleanCode = strtoupper(trim($code));
        $cert = Certificate::with([
            'enrollment',
            'user:usuarios.id,usuarios.nombres,usuarios.apellidos,usuarios.ci',
            'course:cursos.id,cursos.titulo,cursos.slug,cursos.horas,cursos.modalidad,cursos.fecha_inicio,cursos.fecha_fin',
            'issuer:id,nombres,apellidos',
        ])
            ->whereRaw('UPPER(codigo_qr) = ?', [$cleanCode])
            ->first();

        $allByCi = collect();
        if (!$cert) {
            $allByCi = Certificate::with([
                'enrollment',
                'user:usuarios.id,usuarios.nombres,usuarios.apellidos,usuarios.ci',
                'course:cursos.id,cursos.titulo,cursos.slug,cursos.horas,cursos.modalidad,cursos.fecha_inicio,cursos.fecha_fin',
                'issuer:id,nombres,apellidos',
            ])
                ->whereHas('enrollment.user', fn ($u) => $u->whereRaw('UPPER(ci) = ?', [$cleanCode]))
                ->orderByDesc('emitido_en')
                ->get();
            $cert = $allByCi->first();
        }

        if (!$cert) {
            return response()->json([
                'ok' => false,
                'valid' => false,
                'message' => 'No se encontró ningún certificado registrado con ese código QR ni con esa Cédula de Identidad (CI).',
            ], 404);
        }

        $allSettings = Setting::mapaCompleto();
        $serialize = fn ($c) => [
            'verification_code' => $c->verification_code,
            'status' => $c->status,
            'issued_at' => $c->issued_at?->format('Y-m-d'),
            'final_grade' => $c->final_grade,
            'attendance_pct' => $c->attendance_pct,
            'hours_completed' => $c->hours_completed,
            'custom_file_path' => $c->custom_file_path,
            'participant_name' => $c->user?->name,
            'participant_document' => $c->user?->id_document,
            'course_title' => $c->course?->title,
            'course_modality' => $c->course?->modality,
            'issuer_name' => $c->issuer?->name,
        ];

        return response()->json([
            'ok' => true,
            'valid' => $cert->status === 'valid',
            'institution' => $allSettings['institution_name'] ?? 'FEDER',
            'authority' => $allSettings['certificate_authority'] ?? 'Dirección Ejecutiva FEDER',
            'settings' => $allSettings,
            'certificate' => $serialize($cert),
            'matching_certificates' => $allByCi->count() > 1 ? $allByCi->map($serialize)->values() : [],
        ]);
    }
}
