<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class EnrollmentService
{
    /**
     * Inscribe gratuitamente a un participante verificando prerrequisitos bloqueantes (CU3),
     * límite de avance (<50%) y control ACID de cupos con bloqueo pesimista.
     */
    public function enroll(int $userId, int $courseId): array
    {
        return DB::transaction(function () use ($userId, $courseId) {
            $course = Course::with('prerequisites')->where('id', $courseId)->lockForUpdate()->first();

            if (!$course || $course->estado !== 'publicado') {
                return [
                    'ok' => false,
                    'code' => 'closed',
                    'message' => 'Esta capacitación no está disponible para inscripciones.',
                ];
            }

            if ($course->fecha_fin && $course->fecha_fin->copy()->endOfDay()->isPast()) {
                return [
                    'ok' => false,
                    'code' => 'expired',
                    'message' => 'Esta capacitación ya concluyó su fecha límite y dejó de estar disponible.',
                ];
            }

            $existing = Enrollment::where('usuario_id', $userId)
                ->where('curso_id', $courseId)
                ->first();

            if ($existing && $existing->estado !== 'cancelada') {
                return [
                    'ok' => true,
                    'code' => 'already',
                    'enrollment_id' => $existing->id,
                    'message' => "Ya cuentas con inscripción activa en «{$course->titulo}».",
                ];
            }

            foreach ($course->prerequisites as $prereq) {
                $isMandatory = (bool) ($prereq->pivot->obligatorio ?? true);
                if (!$isMandatory) {
                    continue;
                }

                $completedEnrollment = Enrollment::where('usuario_id', $userId)
                    ->where('curso_id', $prereq->id)
                    ->where('estado', 'completada')
                    ->exists();

                $validCert = Certificate::where('estado', 'valido')
                    ->whereHas('enrollment', fn ($q) => $q->where('usuario_id', $userId)->where('curso_id', $prereq->id))
                    ->exists();

                if (!$completedEnrollment && !$validCert) {
                    return [
                        'ok' => false,
                        'code' => 'prerequisite_missing',
                        'prerequisite_course' => [
                            'id' => $prereq->id,
                            'title' => $prereq->titulo,
                            'slug' => $prereq->slug,
                        ],
                        'message' => "Prerrequisito bloqueante: antes de inscribirte en este curso debes aprobar «{$prereq->titulo}».",
                    ];
                }
            }

            if ($course->progress_pct >= 50) {
                return [
                    'ok' => false,
                    'code' => 'cutoff_reached',
                    'message' => 'Esta cohorte ya superó el 50% de avance. Las inscripciones están cerradas.',
                ];
            }

            $taken = Enrollment::where('curso_id', $courseId)
                ->whereIn('estado', ['activa', 'completada'])
                ->count();

            if ($taken >= (int) $course->cupo_maximo) {
                return [
                    'ok' => false,
                    'code' => 'full',
                    'message' => "Los cupos disponibles se agotaron para «{$course->titulo}».",
                ];
            }

            if ($existing) {
                $existing->update([
                    'estado' => 'activa',
                    'inscrito_en' => now(),
                    'completado_en' => null,
                ]);
                $enrollment = $existing;
            } else {
                try {
                    $enrollment = Enrollment::create([
                        'usuario_id' => $userId,
                        'curso_id' => $courseId,
                        'estado' => 'activa',
                        'inscrito_en' => now(),
                    ]);
                } catch (UniqueConstraintViolationException $e) {
                    $dup = Enrollment::where('usuario_id', $userId)->where('curso_id', $courseId)->first();
                    return [
                        'ok' => true,
                        'code' => 'already',
                        'enrollment_id' => $dup?->id,
                        'message' => "Ya cuentas con inscripción activa en «{$course->titulo}».",
                    ];
                }
            }

            AuditLog::record(
                'create',
                'inscripciones',
                "Inscripción gratuita confirmada en curso #{$course->id} ({$course->titulo})",
                $userId
            );

            return [
                'ok' => true,
                'code' => 'enrolled',
                'enrollment_id' => $enrollment->id,
                'message' => "¡Inscripción confirmada en «{$course->titulo}»! Ya puedes ingresar a tu aula virtual.",
            ];
        }, 3);
    }
}
