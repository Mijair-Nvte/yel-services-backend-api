<?php

namespace App\Console\Commands;

use App\Models\OrgCourseLesson;
use App\Services\Academy\LessonDurationService;
use Illuminate\Console\Command;

class SyncLessonDurations extends Command
{
    protected $signature = 'lessons:sync-durations
                            {--force : Recalcula todas las lecciones, aunque ya tengan duración}
                            {--dry-run : Lee las duraciones pero no guarda nada}
                            {--course= : UID de un curso para procesar solo ese}';

    protected $description = 'Lee la duración de los videos de las lecciones (ffprobe) y la guarda en duration_seconds';

    public function handle(LessonDurationService $durations): int
    {
        $query = OrgCourseLesson::query()
            ->whereNotNull('video_path')
            ->where('video_path', '!=', '')
            ->orderBy('id');

        if (! $this->option('force')) {
            $query->where(fn ($q) => $q->whereNull('duration_seconds')->orWhere('duration_seconds', 0));
        }

        if ($courseUid = $this->option('course')) {
            $query->whereHas('module.course', fn ($q) => $q->where('uid', $courseUid));
        }

        $lessons = $query->get();

        if ($lessons->isEmpty()) {
            $this->info('No hay lecciones pendientes.');
            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $this->info(($dryRun ? '[DRY RUN] ' : '')."Procesando {$lessons->count()} lecciones...");

        $updated = 0;
        $failed = [];

        $this->withProgressBar($lessons, function (OrgCourseLesson $lesson) use ($durations, $dryRun, &$updated, &$failed) {
            try {
                $seconds = $durations->syncLesson($lesson, ! $dryRun);

                if ($seconds === null) {
                    $failed[] = [$lesson->id, $lesson->title, 'Duración no disponible'];
                    return;
                }

                $updated++;
            } catch (\Throwable $e) {
                $failed[] = [$lesson->id, $lesson->title, mb_substr($e->getMessage(), 0, 120)];
            }
        });

        $this->newLine(2);
        $this->info(($dryRun ? 'Se leerían' : 'Actualizadas').": {$updated}");

        if (! empty($failed)) {
            $this->warn('Con error: '.count($failed));
            $this->table(['ID', 'Lección', 'Error'], $failed);
        }

        return empty($failed) ? self::SUCCESS : self::FAILURE;
    }
}
