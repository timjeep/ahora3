<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Contractor roles were created when client.view was assigned without client.edit.
     */
    public function up(): void
    {
        Role::query()->each(function (Role $role): void {
            $permissions = $role->permissions ?? [];

            if (! in_array('contractor.client.view', $permissions, true) || in_array('contractor.client.edit', $permissions, true)) {
                return;
            }

            $permissions[] = 'contractor.client.edit';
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
                fn (string $permission): bool => $permission !== 'contractor.client.edit',
            ));
            $role->save();
        });
    }
};
