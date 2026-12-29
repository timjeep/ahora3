<?php

use App\Models\Client;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\JobReportPdf;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('a client organization can save its report date and time formats', function () {
    [$user, , $client] = makeOrganizationUser('client', ['client.edit']);
    $this->actingAs($user);

    $this->get(route('client.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('client/Edit')
            ->has('dateFormats')
            ->has('timeFormats'));

    $this->put(route('client.update'), [
        'name' => 'North Client',
        'date_format' => 'd/m/Y',
        'time_format' => 'g:i A',
    ])->assertRedirect(route('client.show'));

    expect($client->fresh()->date_format)->toBe('d/m/Y')
        ->and($client->fresh()->time_format)->toBe('g:i A');

    $this->get(route('client.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('organization.date_format', '05/12/2026 4:40 PM'));
});

test('a contractor can save a client report date format', function () {
    [$user, , $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['client.view', 'client.edit']);
    $this->actingAs($user);

    $this->get(route('contractor.client.edit', $client))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('contractor/client/Edit')
            ->has('dateFormats')
            ->has('timeFormats'));

    $this->put(route('contractor.client.update', $client), [
        'name' => 'North Client',
        'date_format' => 'Y-m-d',
        'time_format' => 'none',
    ])->assertRedirect(route('contractor.client.edit', $client));

    expect($client->fresh()->date_format)->toBe('Y-m-d')
        ->and($client->fresh()->time_format)->toBe('none');
});

test('an admin can save a client report date format', function () {
    $admin = User::factory()->create(['super_role' => User::SUPERADMIN]);
    $client = Client::query()->create(['name' => 'Metro']);
    $this->actingAs($admin);

    $this->get(route('admin.client.edit', $client))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/client/Edit')
            ->has('dateFormats')
            ->has('timeFormats'));

    $this->put(route('admin.client.update', $client), [
        'name' => 'Metro',
        'date_format' => 'F j, Y',
        'time_format' => 'H:i',
    ])->assertRedirect(route('admin.client.edit', $client));

    expect($client->fresh()->date_format)->toBe('F j, Y')
        ->and($client->fresh()->time_format)->toBe('H:i');
});

test('report chrome uses the client date format and the generated date', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $client->update([
        'date_format' => 'd/m/Y',
        'time_format' => 'g:i A',
    ]);

    $format = $contractor->reportFormats()->create([
        'name' => 'Dated format',
        'definition' => ReportFormatDefinition::normalize([
            'header' => '{{generated_date_time}}',
            'footer' => '{{started}} {{completed}}',
            'front_page_enabled' => true,
            'front_page' => '{{generated_date_time}}',
        ]),
    ]);

    $textId = (string) Str::uuid();
    $definition = FormDefinition::blank();
    $definition['sections'][0]['pages'][0]['blocks'][] = [
        'id' => $textId,
        'type' => 'text',
        'label' => 'Notes',
        'config' => [],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];
    $form = $contractor->forms()->create([
        'name' => 'Dated form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Dated climb',
        'section_kinds' => ['site'],
        'report_format_id' => $format->id,
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'EL303',
        'name' => 'Hatchet Bay',
    ]);
    $started = now()->setTime(8, 15);
    $completed = now()->setTime(16, 40);
    $generated = now()->setTime(17, 5);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Fault Recovery',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_CREATED,
        'started_at' => $started,
        'completed_at' => $completed,
        'report_generated_at' => $generated,
    ]);
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
        'report_format_id' => $format->id,
        'report_format_definition' => $format->chrome(),
    ]);

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('reports.0.chrome.generated_date_time', $generated->format('d/m/Y g:i A'))
            ->where('reports.0.chrome.started', $started->format('d/m/Y'))
            ->where('reports.0.chrome.completed', $completed->format('d/m/Y'))
            ->where('reports.0.chrome.generated_date', now()->format('d/m/Y')));

    $document = app(JobReportPdf::class)->document($job->fresh(), $task);

    expect($document['header_html'])->toContain($generated->format('d/m/Y g:i A'))
        ->and($document['front_page_html'])->toContain($generated->format('d/m/Y g:i A'))
        ->and($document['footer_html'])->toContain($started->format('d/m/Y'))
        ->and($document['footer_html'])->toContain($completed->format('d/m/Y'))
        ->and($document['footer_html'])->not->toContain($started->format('g:i A'))
        ->and($document['footer_html'])->not->toContain($completed->format('g:i A'));
});
