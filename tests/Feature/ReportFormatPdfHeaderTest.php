<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\Role;
use App\Models\Site;
use App\Services\JobReportPdf;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('regenerating a report picks up the current format header in the pdf', function () {
    Storage::fake(config('media.report_disk'));
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $format = $contractor->reportFormats()->create([
        'name' => 'Header format',
        'definition' => ReportFormatDefinition::normalize([
            'header' => '<p>Original header</p>',
            'footer' => '<p>Original footer</p>',
        ]),
    ]);
    $form = $contractor->forms()->create([
        'name' => 'Header form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Header climb',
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

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $format->update([
        'definition' => ReportFormatDefinition::normalize([
            'header' => '<p>Client {{client}}</p>',
            'footer' => '<p>Updated footer Page {{page}} of {{pages}}</p>',
        ]),
    ]);

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $job->refresh()->load('taskTemplates');
    $pinned = $job->taskTemplates->first()->pivot->report_format_definition;
    $media = Media::query()->find($job->taskTemplates->first()->pivot->report_media_id);
    $pdf = (string) Storage::disk($media->disk)->get($media->path);
    $text = pdfVisibleText($pdf);

    expect($pinned['header'])->toContain('{{client}}')
        ->and($text)->toContain('Client '.$client->name)
        ->and($text)->toContain('Updated footer')
        ->and($text)->toContain('Page 1 of')
        ->and($text)->not->toContain('Original header');
});

test('rebuilding a task pdf refreshes the pinned format even when generate is skipped', function () {
    Storage::fake(config('media.report_disk'));
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $format = $contractor->reportFormats()->create([
        'name' => 'Header format',
        'definition' => ReportFormatDefinition::normalize([
            'header' => '<p>Original header</p>',
        ]),
    ]);
    $form = $contractor->forms()->create([
        'name' => 'Header form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Header climb',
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

    app(JobReportPdf::class)->generateTask($job->fresh(), $task->id, true);

    $format->update([
        'definition' => ReportFormatDefinition::normalize([
            'header' => '<p>Latest header</p>',
        ]),
    ]);

    $stale = $job->fresh();
    $stale->load('taskTemplates');
    app(JobReportPdf::class)->generateTask($stale, $task->id, true);

    $pinned = $job->fresh()->taskTemplates()->first()->pivot->report_format_definition;
    $media = Media::query()->find($job->fresh()->taskTemplates()->first()->pivot->report_media_id);
    $text = pdfVisibleText((string) Storage::disk($media->disk)->get($media->path));

    expect($pinned['header'])->toContain('Latest header')
        ->and($text)->toContain('Latest header')
        ->and($text)->not->toContain('Original header');
});

function pdfVisibleText(string $pdf): string
{
    $text = '';
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches) === 0) {
        return $pdf;
    }

    foreach ($matches[1] as $stream) {
        $decoded = @gzuncompress($stream);
        $text .= $decoded !== false ? $decoded : $stream;
    }

    return $text;
}
