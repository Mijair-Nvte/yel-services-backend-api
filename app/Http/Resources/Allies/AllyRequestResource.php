<?php

namespace App\Http\Resources\Allies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AllyRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uid' => $this->uid,
            'ally' => ['name' => $this->ally_name, 'topic' => $this->ally?->topic],
            'service' => $this->service_name,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'state' => $this->state,
            'status' => $this->status->value,
            'notes' => $this->notes,
            'terms' => [
                'accepted_at' => $this->terms_accepted_at,
                'version' => $this->terms_version,
                'disclosure' => $this->accepted_disclosure,
                'text' => $this->accepted_terms,
            ],
            'created_at' => $this->created_at,
        ];
    }
}
