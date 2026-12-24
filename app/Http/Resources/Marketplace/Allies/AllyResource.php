<?php

namespace App\Http\Resources\Marketplace\Allies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Solo datos públicos: nunca exponer los correos del aliado ni el equipo que recibe avisos.
 */
class AllyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uid' => $this->uid,
            'slug' => $this->slug,
            'name' => $this->name,
            'topic' => $this->topic,
            'summary' => $this->summary,
            'keywords' => $this->keywords,
            'logo_url' => $this->logo_url,
            'services' => $this->services->map->only(['uid', 'name', 'description'])->values(),
            'disclosure' => $this->disclosure,
            'terms' => $this->terms,
            'terms_version' => $this->terms_version,
        ];
    }
}
