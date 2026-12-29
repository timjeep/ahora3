<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Contractor roles were created before site.edit was part of the contractor permission list.
     */
    public function up(): void
    {
        Role::query()->each(function (Role $role): void {
            $permissions = $role->permissions ?? [];

            if (! in_array('contractor.site.view', $permissions, true) || in_array('contractor.site.edit', $permissions, true)) {
                return;
            }

            $permissions[] = 'contractor.site.edit';
            $role->permissions = $permissions;
            $role->save();
        });
    }

    public function down(): void
    {
        Role::query()->each(function (Role $role): void {
            $permissions = $role->permissions ?? [];
            $role->permissions = array_values(array_filter(
                $permissions,
                fn (string $permission): bool => $permission !== 'contractor.site.edit',
            ));
            $role->save();
        });
    }
};
