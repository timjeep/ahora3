<?php

use App\Models\Contractor;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('settings store text integer decimal boolean and model values', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    $contractor = Contractor::query()->create(['name' => 'Summit']);
    $this->actingAs($admin);

    $this->post(route('admin.setting.create'), [
        'key' => 'notice',
        'type' => Setting::TYPE_TEXT,
        'value' => 'Hello',
    ])->assertRedirect();

    $this->post(route('admin.setting.create'), [
        'key' => 'retry_limit',
        'type' => Setting::TYPE_INTEGER,
        'value' => 3,
    ])->assertRedirect();

    $this->post(route('admin.setting.create'), [
        'key' => 'tax_rate',
        'type' => Setting::TYPE_DECIMAL,
        'value' => '8.25',
    ])->assertRedirect();

    $this->post(route('admin.setting.create'), [
        'key' => 'maintenance',
        'type' => Setting::TYPE_BOOLEAN,
        'value' => false,
    ])->assertRedirect();

    $this->post(route('admin.setting.create'), [
        'key' => 'default_contractor',
        'type' => Setting::TYPE_MODEL,
        'model' => 'contractor',
        'model_id' => $contractor->id,
    ])->assertRedirect();

    $modelSetting = Setting::query()->where('key', 'default_contractor')->first();

    expect(Setting::query()->where('key', 'notice')->value('value'))->toBe('Hello')
        ->and(Setting::query()->where('key', 'retry_limit')->value('value'))->toBe('3')
        ->and(Setting::query()->where('key', 'tax_rate')->value('value'))->toBe('8.25')
        ->and(Setting::query()->where('key', 'maintenance')->value('value'))->toBe('0')
        ->and($modelSetting->model_type)->toBe('contractor')
        ->and($modelSetting->model_id)->toBe($contractor->id)
        ->and($modelSetting->value)->toBeNull()
        ->and($modelSetting->displayValue())->toBe('Contractor: Summit');
});

test('a model setting must point at a real record', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    $this->actingAs($admin);

    $this->post(route('admin.setting.create'), [
        'key' => 'default_contractor',
        'type' => Setting::TYPE_MODEL,
        'model' => 'contractor',
        'model_id' => 'missing',
    ])->assertSessionHasErrors('model_id');

    $this->post(route('admin.setting.create'), [
        'key' => 'retry_limit',
        'type' => Setting::TYPE_INTEGER,
        'value' => '1.5',
    ])->assertSessionHasErrors('value');
});

test('the settings list filters and sorts through the shared data endpoint', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    Setting::query()->create(['key' => 'beta', 'type' => Setting::TYPE_TEXT, 'value' => 'b']);
    Setting::query()->create(['key' => 'alpha', 'type' => Setting::TYPE_INTEGER, 'value' => '1']);
    $this->actingAs($admin);

    $this->get(route('admin.setting.list'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/setting/List'));

    $this->getJson(route('admin.setting.data', [
        'name' => 'alp',
        'sortBy' => 'key',
        'sortOrder' => 'asc',
        'perPage' => 20,
        'per_page' => 20,
    ]))
        ->assertOk()
        ->assertJsonPath('data.0.key', 'alpha')
        ->assertJsonPath('data.0.type_label', 'Integer')
        ->assertJsonPath('data.0.display', '1')
        ->assertJsonPath('pagination.filtered', 1);
});

test('setting options lists records for the selected model', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    Contractor::query()->create(['name' => 'Summit']);
    $this->actingAs($admin);

    $this->getJson(route('admin.setting.options', ['model' => 'contractor']))
        ->assertOk()
        ->assertJsonFragment(['name' => 'Summit']);

    [$user] = makeOrganizationUser();
    $this->actingAs($user)
        ->getJson(route('admin.setting.options', ['model' => 'contractor']))
        ->assertUnauthorized();
});
