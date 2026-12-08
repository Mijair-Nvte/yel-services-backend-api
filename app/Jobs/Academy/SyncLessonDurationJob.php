<?php

namespace App\Jobs\Academy;

use App\Models\OrgCourseLesson;
use App\Services\Academy\LessonDurationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Se dispara automáticamente cuando se crea una lección con video o se cambia su video.
 */
class SyncLessonDurationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** Segundos entre reintentos (el archivo puede tardar en estar disponible en R2) */
    public array $backoff = [30, 120];

    public function __construct(public int $lessonId)
    {
    }

    public function handle(LessonDurationService $durations): void
    {
        $lesson = OrgCourseLesson::find($this->lessonId);

        if (! $lesson || empty($lesson->video_path)) {
            return;
        }

        $seconds = $durations->syncLesson($lesson);

        Log::info('Duración de lección actualizada', [
            'lesson_id' => $lesson->id,
            'duration_seconds' => $seconds,
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Log::warning('No se pudo leer la duración de la lección', [
            'lesson_id' => $this->lessonId,
            'error' => $e->getMessage(),
        ]);
    }
}
