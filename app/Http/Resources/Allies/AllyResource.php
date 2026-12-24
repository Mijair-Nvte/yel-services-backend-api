<?php

namespace App\Http\Resources\Allies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Aliado como lo ve el equipo en el dashboard. */
class AllyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uid' => $this->uid,
            'name' => $this->name,
            'topic' => $this->topic,
            'slug' => $this->slug,
            'summary' => $this->summary,
            'keywords' => $this->keywords,
            'logo_url' => $this->logo_url,
            'notification_emails' => $this->notification_emails ?? [],
            'recipients' => $this->recipients->map->only(['id', 'name', 'email'])->values(),
            'disclosure' => $this->disclosure,
            'terms' => $this->terms,
            'terms_version' => $this->terms_version,
            'is_active' => $this->is_active,
            'services' => $this->services->map->only(['uid', 'name', 'description', 'is_active'])->values(),
            'requests_count' => $this->requests_count,
        ];
    }
}
