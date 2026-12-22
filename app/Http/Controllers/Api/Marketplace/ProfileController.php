<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\ProfileRequest;
use App\Http\Resources\Marketplace\ProfileResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Datos personales de quien inició sesión.
 */
class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return ProfileResource::make($request->user()->load('profile'));
    }

    public function update(ProfileRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            $user->profile()->updateOrCreate([], $data);
            // El saludo, los correos y las compras usan el nombre completo de la cuenta.
            $user->update(['name' => trim("{$data['first_name']} {$data['last_name']}")]);
        });

        return ProfileResource::make($user->load('profile'));
    }
}
