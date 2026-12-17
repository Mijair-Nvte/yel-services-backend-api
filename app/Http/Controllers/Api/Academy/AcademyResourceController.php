<?php

namespace App\Http\Controllers\Api\Academy;

use App\Enums\SharePlatform;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Folder;
use App\Models\OrgCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

/**
 * Recursos compartidos con Créalo (app móvil y web). Solo lectura.
 * Compartir una carpeta incluye todas sus subcarpetas.
 */
class AcademyResourceController extends Controller
{
    /** Minutos que dura el enlace firmado para abrir un archivo. */
    private const LINK_MINUTES = 30;

    /**
     * 📂 Carpetas compartidas con Créalo.
     */
    public function index(string $companyUid): JsonResponse
    {
        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();

        $folders = Folder::where('org_company_id', $company->id)
            ->forPlatform(SharePlatform::Crealo->value)
            ->withCount(['children', 'documents'])
            ->orderBy('order')
            ->orderBy('name')
            ->get()
            // Si su carpeta padre ya se ve, la subcarpeta aparece dentro de ella y no aquí
            ->reject(fn (Folder $folder) => $folder->parent?->isVisibleOn(SharePlatform::Crealo) ?? false)
            ->values();

        return response()->json(['data' => $folders->map($this->formatFolder(...))]);
    }

    /**
     * 📁 Contenido de una carpeta (subcarpetas + archivos).
     */
    public function show(string $companyUid, string $folderUid): JsonResponse
    {
        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();

        $folder = Folder::where('org_company_id', $company->id)
            ->where('uid', $folderUid)
            ->withCount(['children', 'documents'])
            ->firstOrFail();

        abort_unless($folder->isVisibleOn(SharePlatform::Crealo), 404);

        $children = $folder->children()
            ->withCount(['children', 'documents'])
            ->orderBy('order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => [
                'folder' => $this->formatFolder($folder),
                'folders' => $children->map($this->formatFolder(...)),
                'documents' => $folder->documents()->latest()->get()->map(fn (Document $document) => [
                    'uid' => $document->uid,
                    'title' => $document->title,
                    'description' => $document->description,
                    'mime_type' => $document->mime_type,
                    'file_size' => $document->file_size,
                ]),
            ],
        ]);
    }

    /**
     * 🔗 Enlace temporal para abrir un archivo.
     */
    public function link(string $companyUid, string $documentUid): JsonResponse
    {
        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();

        $document = Document::where('org_company_id', $company->id)
            ->where('uid', $documentUid)
            ->firstOrFail();

        abort_unless($document->folder?->isVisibleOn(SharePlatform::Crealo) ?? false, 404);

        $url = Storage::disk($document->storage_service)->temporaryUrl(
            $document->file_url,
            now()->addMinutes(self::LINK_MINUTES),
            array_filter([
                'ResponseContentType' => $document->mime_type,
                'ResponseContentDisposition' => 'inline',
            ])
        );

        return response()->json(['data' => ['url' => $url]]);
    }

    private function formatFolder(Folder $folder): array
    {
        return [
            'uid' => $folder->uid,
            'name' => $folder->name,
            'folders_count' => $folder->children_count,
            'documents_count' => $folder->documents_count,
        ];
    }
}
