<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\ReportFormat;
use App\Models\Role;
use App\Models\Site;
use App\Services\JobReportPdf;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('saving a report format keeps table headers and a front page', function () {
    [$user] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $this->actingAs($user);

    $this->post(route('report-format.create'))->assertRedirect();
    $format = ReportFormat::query()->first();
    $header = '<table data-borders="on"><tbody><tr><th>Site Id</th><td><span data-report-token="site_id"></span></td></tr></tbody></table>';
    $frontPage = '<h1>Fault Recovery</h1><p><span data-report-token="site_name"></span></p>';

    $this->put(route('report-format.update', $format), [
        'name' => 'Field report',
        'definition' => array_replace_recursive(ReportFormatDefinition::blank(), [
            'header' => $header,
            'front_page_enabled' => true,
            'front_page' => $frontPage,
            'front_page_photo' => true,
            'cover_title' => 'Fault Recovery',
            'footer' => '{{generated_date}}',
        ]),
    ])->assertRedirect(route('report-format.edit', $format));

    $saved = $format->fresh()->chrome();

    expect($saved['header'])->toBe($header)
        ->and($saved['front_page_enabled'])->toBeTrue()
        ->and($saved['front_page'])->toBe($frontPage)
        ->and($saved['front_page_photo'])->toBeTrue()
        ->and($saved['cover_title'])->toBe('Fault Recovery');

    $this->get(route('report-format.edit', $format))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('report-format/Edit')
            ->where('format.definition.front_page_enabled', true)
            ->where('format.definition.front_page', $frontPage)
            ->where('format.definition.header', $header));
});

test('a generated report pdf includes the front page and header table', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $format = $contractor->reportFormats()->create([
        'name' => 'Cover format',
        'definition' => ReportFormatDefinition::normalize([
            'header' => '<table data-borders="on"><tbody><tr><th>Site Id</th><td>{{site_id}}</td></tr></tbody></table>',
            'front_page_enabled' => true,
            'front_page' => '<h1>{{cover_title}}</h1><p>{{task}}</p><p>{{site_name}}</p>',
            'cover_title' => 'Tower inspection',
            'footer' => '{{generated_date}}',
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
        'name' => 'Cover form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Cover climb',
        'section_kinds' => ['site'],
        'report_format_id' => $format->id,
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'EL303',
        'name' => 'Hatchet Bay',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Fault Recovery',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_CREATED,
    ]);
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
        'report_format_id' => $format->id,
        'report_format_definition' => $format->chrome(),
    ]);

    $document = app(JobReportPdf::class)->document($job->fresh(), $task);
    $html = view('reports.job-pdf', $document)->render();

    expect($document['format']['front_page_enabled'])->toBeTrue()
        ->and($document['chrome']['task'])->toBe('Cover climb')
        ->and($document['chrome']['cover_title'])->toBe('Tower inspection')
        ->and($document['front_page_html'])->toContain('Tower inspection')
        ->and($document['front_page_html'])->toContain('Cover climb')
        ->and($document['front_page_html'])->toContain('Hatchet Bay')
        ->and($document['header_html'])->toContain('EL303')
        ->and($document['header_html'])->toContain('report-chrome-table')
        ->and($html)->toContain('front-page')
        ->and($html)->toContain('Tower inspection')
        ->and($html)->toContain('Cover climb')
        ->and($html)->toContain('EL303')
        ->and($html)->not->toContain('front-cover');
});

test('a front page does not insert the cover title unless the token is placed', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $format = $contractor->reportFormats()->create([
        'name' => 'Cover format',
        'definition' => ReportFormatDefinition::normalize([
            'front_page_enabled' => true,
            'front_page' => '<p>{{task}}</p><p>{{site_name}}</p>',
            'cover_title' => '',
        ]),
    ]);

    $form = $contractor->forms()->create([
        'name' => 'Cover form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Fault Recovery',
        'section_kinds' => ['site'],
        'report_format_id' => $format->id,
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'AB011',
        'name' => 'Abaco Headend',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'Test',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_CREATED,
    ]);
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
        'report_format_id' => $format->id,
        'report_format_definition' => $format->chrome(),
    ]);

    $document = app(JobReportPdf::class)->document($job->fresh(), $task);
    $html = view('reports.job-pdf', $document)->render();

    expect($document['chrome']['cover_title'])->toBe('')
        ->and($document['front_page_html'])->toContain('Fault Recovery')
        ->and(substr_count($document['front_page_html'], 'Fault Recovery'))->toBe(1)
        ->and($html)->toContain('Fault Recovery')
        ->and($html)->not->toContain('front-cover');
});
