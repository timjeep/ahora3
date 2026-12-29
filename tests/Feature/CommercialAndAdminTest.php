<?php

use App\Models\Client;
use App\Models\Contractor;
use App\Models\Invitation;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

test('contractors manage clients quotes and invoices inside their organization', function () {
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'client.view', 'client.edit', 'quote.view', 'quote.edit', 'invoice.view', 'invoice.edit',
    ]);
    $this->actingAs($user);

    $this->get(route('contractor.client.list'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('contractor/client/List'));

    $this->get(route('contractor.client.new'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('contractor/client/Edit')->where('client', null));

    $this->post(route('contractor.client.create'), [
        'name' => 'Harbor',
        'email' => 'harbor@example.com',
    ])->assertRedirect();

    $client = Client::query()->where('name', 'Harbor')->first();
    expect($contractor->clients()->whereKey($client->id)->exists())->toBeTrue();

    $this->get(route('contractor.client.edit', $client))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('contractor/client/Edit')->where('client.name', 'Harbor'));

    $this->getJson(route('contractor.client.data', ['name' => 'Harbor']))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Harbor')
        ->assertJsonMissingPath('data.0.sites');

    $site = $contractor->sites()->create([
        'identifier' => 'SITE-3',
        'name' => 'Harbor roof',
    ]);

    $this->post(route('contractor.client.assign-site', $client), [
        'site_id' => $site->id,
        'owner' => 1,
    ])->assertRedirect(route('contractor.client.edit', $client));

    expect($site->clients()->whereKey($client->id)->wherePivot('owner', 1)->exists())->toBeTrue();

    $this->post(route('quote.create'), [
        'number' => 'Q-100',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'status' => Quote::STATUS_SENT,
        'amount' => 1250,
        'notes' => 'Climb and report',
    ])->assertRedirect();

    $quote = Quote::query()->first();
    $contractor->invoices()->create([
        'number' => 'INV-100',
        'client_id' => $client->id,
        'quote_id' => $quote->id,
        'status' => Invoice::STATUS_DRAFT,
        'amount' => 1250,
    ]);

    expect(Invoice::query()->count())->toBe(1);

    $this->get(route('quote.list'))->assertOk()->assertInertia(fn ($page) => $page->component('quote/List')->has('quotes', 1));
    $this->get(route('invoice.list'))->assertOk()->assertInertia(fn ($page) => $page->component('invoice/List'));
    $this->getJson(route('invoice.data', ['name' => 'INV-100']))
        ->assertOk()
        ->assertJsonPath('data.0.number', 'INV-100');
});

test('super admins manage contractors clients settings and invitations', function () {
    Mail::fake();

    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    $this->actingAs($admin);

    $this->post(route('admin.contractor.create'), [
        'name' => 'Summit',
        'email' => 'summit@example.com',
        'domain' => 'summit.test',
        'active' => true,
        'units' => 'metric',
    ])->assertRedirect();

    $contractor = Contractor::query()->where('name', 'Summit')->first();
    expect($contractor->domain)->toBe('summit.test');

    $this->get(route('admin.contractor.goto', $contractor))->assertRedirect(route('contractor.dashboard'));
    expect($admin->fresh()->current_roleable_id)->toBe($contractor->id);

    $this->post(route('admin.client.create'), [
        'name' => 'Metro',
        'email' => 'metro@example.com',
    ])->assertRedirect();

    $client = Client::query()->where('name', 'Metro')->first();
    $this->get(route('admin.client.list'))->assertOk()->assertInertia(fn ($page) => $page->component('admin/client/List'));

    $this->post(route('admin.setting.create'), [
        'key' => 'support_email',
        'type' => 'text',
        'value' => 'help@example.com',
    ])->assertRedirect();

    expect(Setting::query()->where('key', 'support_email')->value('value'))->toBe('help@example.com');

    $role = Role::query()->create([
        'name' => 'Contractor crew',
        'slug' => 'contractor-crew',
        'permissions' => ['contractor.job.do'],
    ]);

    $this->post(route('admin.invitation.create'), [
        'email' => 'crew@example.com',
        'invitable_type' => 'contractor',
        'contractor_id' => $contractor->id,
        'role_id' => $role->id,
    ])->assertRedirect(route('admin.user.list'));

    $invitation = Invitation::query()->first();
    expect($invitation->isValid())->toBeTrue();

    auth()->logout();

    $this->get(route('invitation.show', $invitation->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('auth/AcceptInvitation'));

    $this->post(route('invitation.accept', $invitation->token), [
        'name' => 'Crew Member',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('home'));

    $crew = User::query()->where('email', 'crew@example.com')->first();
    expect($crew)->not->toBeNull()
        ->and($crew->current_roleable_id)->toBe($contractor->id)
        ->and($invitation->fresh()->accepted_at)->not->toBeNull();
});
