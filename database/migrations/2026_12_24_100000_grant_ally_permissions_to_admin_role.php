<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Los administradores ven y gestionan Aliados, igual que el resto de los módulos.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['view_allies', 'manage_allies'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->adminRole()?->givePermissionTo(self::PERMISSIONS);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->adminRole()?->revokePermissionTo(self::PERMISSIONS);
    }

    private function adminRole(): ?Role
    {
        return Role::where('name', 'admin')->where('guard_name', 'web')->whereNull('org_company_id')->first();
    }
};
