<?php

namespace App\Services\Community;

use App\Models\CommunityGroup;
use App\Models\MediaAttachment;
use App\Models\User;
use App\Services\R2StorageService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fotos y audios de Comunidad en el bucket privado: se suben directo a R2 y se ven con enlaces temporales.
 */
class CommunityMediaService
{
    /** Por cada tipo de archivo: formatos permitidos (con su extensión), peso y cuántos caben en una publicación. */
    private const KINDS = [
        'image' => [
            'types' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
            'max_mb' => 10,
            'max_per_post' => 10,
        ],
        'audio' => [
            // M4A (AAC) y MP3: se escuchan en iPhone, Android y cualquier navegador
            'types' => ['audio/mp4' => 'm4a', 'audio/mpeg' => 'mp3'],
            'max_mb' => 25,
            'max_per_post' => 1,
        ],
    ];

    private const MAX_AUDIO_SECONDS = 600;

    private const LINK_MINUTES = 60;

    public function __construct(private R2StorageService $storage) {}

    /** Reglas para pedir un enlace de subida. */
    public static function uploadRules(): array
    {
        return [
            'file_name' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', Rule::in(collect(self::KINDS)->flatMap(fn (array $kind) => array_keys($kind['types'])))],
            // La mide quien sube el archivo; sirve para mostrarla antes de reproducir
            'duration_seconds' => [
                'required_if:mime_type,'.implode(',', array_keys(self::KINDS['audio']['types'])),
                'nullable', 'integer', 'min:1', 'max:'.self::MAX_AUDIO_SECONDS,
            ],
        ];
    }

    /** Reglas de los archivos al crear una publicación. claim() revisa el límite de cada tipo. */
    public static function attachRules(): array
    {
        return [
            'media' => ['nullable', 'array', 'max:'.collect(self::KINDS)->sum('max_per_post')],
            'media.*' => ['string', 'distinct'],
        ];
    }

    /**
     * @param  array{file_name: string, mime_type: string, duration_seconds?: int|null}  $file  Validado con uploadRules()
     * @return array{uid: string, upload_url: string}
     */
    public function presign(CommunityGroup $group, User $user, array $file): array
    {
        $kind = str_starts_with($file['mime_type'], 'audio/') ? 'audio' : 'image';

        $upload = $this->storage->generatePresignedUrl(
            'r2',
            "{$group->company->uid}/community/{$group->uid}",
            "{$kind}.".self::KINDS[$kind]['types'][$file['mime_type']],
            $file['mime_type']
        );

        $media = MediaAttachment::create([
            'org_company_id' => $group->org_company_id,
            'uploaded_by' => $user->id,
            'kind' => $kind,
            'path' => $upload['key'],
            'file_name' => $file['file_name'],
            'mime_type' => $file['mime_type'],
            'duration_seconds' => $kind === 'audio' ? $file['duration_seconds'] : null,
        ]);

        return ['uid' => $media->uid, 'upload_url' => $upload['upload_url']];
    }

    /**
     * Comprueba que las subidas sean de esta persona, de este grupo, sin usar, y que el archivo exista.
     *
     * @param  string[]  $uids
     * @param  string[]  $kinds  Tipos de archivo que se aceptan
     * @return Collection<int, MediaAttachment> En el orden recibido
     */
    public function claim(CommunityGroup $group, User $user, array $uids, array $kinds = ['image', 'audio']): Collection
    {
        $found = MediaAttachment::where('org_company_id', $group->org_company_id)
            ->where('uploaded_by', $user->id)
            ->where('status', 'pending')
            ->whereNull('attachable_id')
            ->where('path', 'like', "%/community/{$group->uid}/%")
            ->whereIn('kind', $kinds)
            ->whereIn('uid', $uids)
            ->get()
            ->keyBy('uid');

        foreach ($found->countBy('kind') as $kind => $count) {
            $max = self::KINDS[$kind]['max_per_post'];
            $this->failIf($count > $max, $kind === 'audio' ? 'Solo puedes poner un audio por publicación.' : "Puedes poner hasta {$max} fotos.");
        }

        return collect($uids)->map(function (string $uid) use ($found) {
            $media = $found->get($uid);
            $disk = Storage::disk('r2');
            $this->failIf(! $media || ! $disk->exists($media->path), 'Uno de los archivos no se subió correctamente. Intenta de nuevo.');

            $media->file_size = $disk->size($media->path);
            $maxMb = self::KINDS[$media->kind]['max_mb'];
            $this->failIf($media->file_size > $maxMb * 1024 * 1024, $media->kind === 'audio'
                ? "El audio puede pesar hasta {$maxMb} MB."
                : "Cada foto puede pesar hasta {$maxMb} MB.");

            return $media;
        });
    }

    /** Borra lo que se subió antes de $before y nunca se publicó. Devuelve cuántos archivos quitó. */
    public function deleteAbandoned(CarbonInterface $before): int
    {
        $deleted = 0;

        MediaAttachment::where('status', 'pending')
            ->whereNull('attachable_id')
            ->where('created_at', '<', $before)
            ->where('path', 'like', '%/community/%')
            ->eachById(function (MediaAttachment $media) use (&$deleted) {
                Storage::disk($media->disk)->delete($media->path);
                $media->forceDelete();
                $deleted++;
            });

        return $deleted;
    }

    /** @param  iterable<MediaAttachment>  $attachments */
    public function delete(iterable $attachments): void
    {
        foreach ($attachments as $media) {
            Storage::disk($media->disk)->delete($media->path);
            $media->delete();
        }
    }

    public function url(string $path): string
    {
        return Storage::disk('r2')->temporaryUrl($path, now()->addMinutes(self::LINK_MINUTES));
    }

    private function failIf(bool $condition, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['media' => $message]);
        }
    }
}
