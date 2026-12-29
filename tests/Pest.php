<?php

use App\Models\Client;
use App\Models\Contractor;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function makeOrganizationUser(string $mode = 'contractor', array $permissions = []): array
{
    $contractor = Contractor::query()->create(['name' => 'Acme']);
    $client = Client::query()->create(['name' => 'North Client']);
    $contractor->clients()->attach($client->id);

    $roleable = $mode === 'client' ? $client : $contractor;
    $stored = array_map(
        fn (string $permission): string => str_contains($permission, '.') && ! str_starts_with($permission, $mode.'.')
            ? $mode.'.'.$permission
            : $permission,
        $permissions,
    );

    $role = Role::query()->create([
        'name' => ucfirst($mode).' manager',
        'slug' => $mode.'-manager',
        'permissions' => $stored,
    ]);

    $user = User::factory()->create([
        'current_roleable_type' => $roleable::class,
        'current_roleable_id' => $roleable->id,
    ]);

    $user->roleAssignments()->create([
        'role_id' => $role->id,
        'roleable_type' => $roleable::class,
        'roleable_id' => $roleable->id,
    ]);

    return [$user, $contractor, $client];
}
