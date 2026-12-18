<?php

namespace App\Console\Commands;

use App\Services\Community\CommunityMediaService;
use Illuminate\Console\Command;

class CleanCommunityUploads extends Command
{
    protected $signature = 'community:clean-uploads {--hours=24 : Antigüedad mínima de la subida}';

    protected $description = 'Borra del bucket las fotos y audios de Comunidad que se subieron y nunca se publicaron';

    public function handle(CommunityMediaService $media): int
    {
        // Al menos una hora: nunca toca algo que alguien está por publicar
        $deleted = $media->deleteAbandoned(now()->subHours(max(1, (int) $this->option('hours'))));
        $this->info("Archivos borrados: {$deleted}");

        return self::SUCCESS;
    }
}
