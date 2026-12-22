<?php

namespace App\Http\Resources\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Las cuentas creadas en otras plataformas pueden tener el perfil vacío.
        [$firstName, $lastName] = explode(' ', trim($this->name), 2) + [1 => null];
        $hasProfileName = filled($this->profile?->first_name);

        return [
            'email' => $this->email,
            'first_name' => $hasProfileName ? $this->profile->first_name : $firstName,
            'last_name' => $hasProfileName ? $this->profile->last_name : $lastName,
            'phone' => $this->profile?->phone,
        ];
    }
}
