<?php

use App\Models\Answer;
use App\Models\Antenna;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Notification;
use App\Models\NotificationUser;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function publishedFormDefinition(): array
{
    $definition = FormDefinition::blank();
    $definition['sections'][] = FormDefinition::section('antenna');
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => (string) Str::uuid(),
        'type' => 'text',
        'label' => 'Site name',
        'config' => [],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];
    $definition['sections'][1]['pages'][0]['blocks'][] = [
        'id' => (string) Str::uuid(),
        'type' => 'number',
        'label' => 'Height',
        'config' => [],
        'reportStyle' => ['textSize' => 'base', 'width' => 'half', 'tone' => 'accent'],
    ];

    return FormDefinition::normalize($definition);
}

test('a contractor can save and publish a form document', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('form.create'))->assertRedirect();

    $form = Form::query()->first();
    expect($form)->not->toBeNull()
        ->and($form->status)->toBe(Form::STATUS_DRAFT)
        ->and($form->definition['sections'])->toHaveCount(1)
        ->and($form->definition['sections'][0]['kind'])->toBe('site');

    $definition = publishedFormDefinition();

    $this->put(route('form.update', $form), [
        'name' => 'Tower inspection',
        'definition' => $definition,
    ])->assertRedirect(route('form.edit', $form));

    $this->post(route('form.publish', $form), [
        'name' => 'Tower inspection',
        'definition' => $definition,
    ])->assertRedirect(route('form.edit', $form));

    $form->refresh();
    expect($form->status)->toBe(Form::STATUS_PUBLISHED)
        ->and($form->published_version_id)->not->toBeNull()
        ->and($form->versions)->toHaveCount(1)
        ->and($form->definition['sections'][0]['reportOrder'])->not->toBeEmpty();

    $this->get(route('form.list'))->assertOk()->assertInertia(fn ($page) => $page->component('form/List'));
    $this->getJson(route('form.data', ['name' => 'Tower']))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Tower inspection');
});

test('a form cannot be saved without its site section', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('form.create'))->assertRedirect();
    $form = Form::query()->first();
    $definition = publishedFormDefinition();
    $definition['sections'] = array_values(array_filter(
        $definition['sections'],
        fn (array $section): bool => $section['kind'] !== 'site',
    ));

    $this->from(route('form.edit', $form))
        ->put(route('form.update', $form), [
            'name' => 'Tower inspection',
            'definition' => $definition,
        ])
        ->assertRedirect(route('form.edit', $form))
        ->assertSessionHasErrors('definition.sections');
});

test('a client cannot open the form builder', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CLIENT, ['form.view']);
    $this->actingAs($user);

    $this->get(route('form.list'))->assertNotFound();
});

test('jobs pin a published form and repeat equipment sections', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view', 'client.view', 'client.edit',
    ]);
    $this->actingAs($user);

    $form = $contractor->forms()->create([
        'name' => 'Tower inspection',
        'status' => Form::STATUS_DRAFT,
        'definition' => publishedFormDefinition(),
    ]);
    $form->publish();

    $taskId = null;
    $this->post(route('task.create'), [
        'name' => 'Climb',
        'form_id' => $form->id,
        'section_kinds' => ['site', 'antenna'],
    ])->assertRedirect();
    $taskId = $contractor->taskTemplates()->first()->id;
    $this->getJson(route('task.data', ['name' => 'Climb']))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Climb');

    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-1',
        'name' => 'North tower',
    ]);
    $antenna = Antenna::query()->create([
        'site_id' => $site->id,
        'client_id' => $client->id,
        'identifier' => 'ANT-1',
        'height' => 30,
        'azimuth' => 10,
        'sector' => 'A',
        'mdt' => 1,
        'status' => Antenna::STATUS_ACTIVE,
    ]);

    $photos = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Photos',
        'section_kinds' => ['site'],
    ]);

    $this->post(route('job.create'), [
        'name' => 'November visit',
        'task_template_ids' => [$taskId],
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertSessionHasErrors('assigned_on');

    $this->post(route('job.create'), [
        'name' => 'November visit',
        'task_template_ids' => [$taskId, $photos->id],
        'assigned_on' => '2026-11-12',
        'site_id' => $site->id,
        'client_id' => $client->id,
    ])->assertSessionHasErrors('assignee_ids');

    $this->post(route('job.create'), [
        'name' => 'November visit',
        'task_template_ids' => [$taskId, $photos->id],
        'assigned_on' => '2026-11-12',
        'po_number' => 'PO-9',
        'scope' => 'Climb and photograph',
        'notes' => 'Bring a harness',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertRedirect();

    $job = FieldJob::query()->first();
    expect($job->form_version_id)->toBe($form->published_version_id)
        ->and($job->assigned_on->toDateString())->toBe('2026-11-12')
        ->and($job->po_number)->toBe('PO-9')
        ->and($job->scope)->toBe('Climb and photograph')
        ->and($job->taskTemplates()->orderByPivot('task_order')->pluck('task_templates.id')->all())->toBe([$taskId, $photos->id])
        ->and($job->assignees()->pluck('users.id')->all())->toBe([$user->id])
        ->and($job->status)->toBe(FieldJob::STATUS_CREATED)
        ->and($site->fresh()->clients()->whereKey($client->id)->exists())->toBeTrue();

    $this->getJson(route('job.data', ['from' => '2026-11-12', 'to' => '2026-11-12']))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'November visit')
        ->assertJsonPath('data.0.job_date', '2026-11-12');

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Fill')
            ->has('sections', 2)
            ->where('sections.1.instances.0.equipment_id', $antenna->id));

    $definition = $form->fresh()->publishedVersion->definition;
    $siteBlock = $definition['sections'][0]['pages'][0]['blocks'][0]['id'];
    $antennaBlock = $definition['sections'][1]['pages'][0]['blocks'][0]['id'];

    $this->put(route('job.answers', $job), [
        'answers' => [
            [
                'block_id' => $siteBlock,
                'section_kind' => 'site',
                'equipment_type' => null,
                'equipment_id' => null,
                'value' => ['text' => 'North tower'],
            ],
            [
                'block_id' => $antennaBlock,
                'section_kind' => 'antenna',
                'equipment_type' => Antenna::class,
                'equipment_id' => $antenna->id,
                'value' => ['text' => '30'],
            ],
        ],
    ])->assertRedirect(route('job.fill', $job));

    expect(Answer::query()->count())->toBe(2);

    $watcher = User::factory()->create([
        'current_roleable_type' => $contractor::class,
        'current_roleable_id' => $contractor->id,
    ]);
    $watcher->roleAssignments()->create([
        'role_id' => $user->currentRole()->id,
        'roleable_type' => $contractor::class,
        'roleable_id' => $contractor->id,
    ]);

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $job->refresh();
    expect($job->report_status)->toBe(FieldJob::REPORT_GENERATED)
        ->and($job->status)->toBe(FieldJob::STATUS_COMPLETED)
        ->and(Notification::query()->where('type', Notification::TYPE_REPORT_READY)->exists())->toBeTrue()
        ->and(NotificationUser::query()->where('user_id', $watcher->id)->exists())->toBeTrue();

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('sections.0.instances.0.blocks.0.value.text', 'North tower')
            ->where('sections.1.instances.0.label', 'ANT-1'));
});

test('clients see their jobs and can approve a generated report', function () {
    [$contractorUser, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.edit', 'job.edit', 'job.view', 'report.view',
    ]);

    $form = $contractor->forms()->create([
        'name' => 'Tower inspection',
        'status' => Form::STATUS_DRAFT,
        'definition' => publishedFormDefinition(),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-2',
        'name' => 'South tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Client review',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_COMPLETED,
        'report_status' => FieldJob::REPORT_GENERATED,
    ]);

    $clientRole = Role::query()->create([
        'name' => 'Client viewer',
        'slug' => 'client-viewer',
        'permissions' => ['client.job.view', 'client.report.view', 'client.job_report.view'],
    ]);
    $clientUser = User::factory()->create([
        'current_roleable_type' => $client::class,
        'current_roleable_id' => $client->id,
    ]);
    $clientUser->roleAssignments()->create([
        'role_id' => $clientRole->id,
        'roleable_type' => $client::class,
        'roleable_id' => $client->id,
    ]);

    $this->actingAs($clientUser);
    $this->get(route('job.list'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('job/List')->where('mine', false));
    $this->getJson(route('job.data'))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Client review');
    $this->getJson(route('job.data', ['from' => '2099-01-01', 'to' => '2099-01-02']))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->post(route('job.approve', $job))->assertRedirect(route('job.report', $job));
    expect($job->fresh()->report_status)->toBe(FieldJob::REPORT_APPROVED);

    $other = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.view']);
    $this->actingAs($other[0]);
    $this->get(route('job.edit', $job))->assertNotFound();

    expect($contractorUser->id)->not->toBe($clientUser->id);
});
