<?php

namespace App\Services\Academy;

use App\Models\OrgCourseLesson;
use Symfony\Component\Process\Process;

/**
 * Lee la duración de los videos de las lecciones con ffprobe (FFmpeg).
 * ffprobe lee solo los metadatos desde la URL de R2: no descarga el video completo.
 */
class LessonDurationService
{
    /**
     * Duración en segundos del video de una URL, o null si no se pudo leer.
     *
     * @throws \RuntimeException si ffprobe falla (no instalado, URL inválida, video corrupto)
     */
    public function probeSeconds(string $url): ?int
    {
        $process = new Process([
            config('services.ffprobe.path', 'ffprobe'),
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $url,
        ]);

        $process->setTimeout((int) config('services.ffprobe.timeout', 120));
        $process->run();

        if (! $process->isSuccessful()) {
            $error = trim($process->getErrorOutput());
            throw new \RuntimeException($error !== '' ? $error : 'ffprobe terminó con error');
        }

        $output = trim($process->getOutput());

        if (! is_numeric($output) || (float) $output <= 0) {
            return null;
        }

        return (int) round((float) $output);
    }

    /**
     * Calcula y guarda la duración de una lección. Devuelve los segundos o null.
     */
    public function syncLesson(OrgCourseLesson $lesson, bool $save = true): ?int
    {
        $url = $lesson->video_url;

        if (empty($url)) {
            return null;
        }

        $seconds = $this->probeSeconds($url);

        if ($seconds !== null && $save) {
            // saveQuietly: no vuelve a disparar el evento "saved" del modelo
            $lesson->forceFill(['duration_seconds' => $seconds])->saveQuietly();
        }

        return $seconds;
    }
}
