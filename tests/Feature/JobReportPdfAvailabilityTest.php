<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * @return array{0: User, 1: FieldJob}
 */
function reportPdfAvailabilityJob(): array
{
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);

    $form = $contractor->forms()->create([
        'name' => 'PDF form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'PDF climb',
        'section_kinds' => ['site'],
    ]);
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-PDF',
        'name' => 'PDF tower',
    ]);
    $job = $contractor->fieldJobs()->create([
        'name' => 'PDF visit',
        'client_id' => $client->id,
        'site_id' => $site->id,
        'task_template_id' => $task->id,
        'form_version_id' => $version->id,
        'status' => FieldJob::STATUS_IN_PROGRESS,
        'assigned_on' => '2026-12-27',
    ]);
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
    ]);
    $job->assignees()->attach($user->id);

    return [$user, $job];
}

test('the report page hides the pdf download until a pdf file exists', function () {
    [$user, $job] = reportPdfAvailabilityJob();
    $this->actingAs($user);

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('hasPdf', false)
            ->where('reports.0.pdf_url', null));

    $this->get(route('job.report-pdf', ['job' => $job, 'task' => $job->taskTemplates()->first()->id]))
        ->assertNotFound();
});

test('generating a report stores a pdf and exposes the download', function () {
    Storage::fake('local');
    [$user, $job] = reportPdfAvailabilityJob();
    $this->actingAs($user);

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $job->refresh()->load('taskTemplates');
    $taskId = $job->taskTemplates->first()->id;
    $media = Media::query()->find($job->taskTemplates->first()->pivot->report_media_id);

    expect($media)->not->toBeNull()
        ->and($media->disk)->toBe(config('media.report_disk'))
        ->and(Storage::disk(config('media.report_disk'))->exists($media->path))->toBeTrue();

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('hasPdf', true)
            ->where('reports.0.pdf_url', route('job.report-pdf', ['job' => $job, 'task' => $taskId])));

    $this->get(route('job.report-pdf', ['job' => $job, 'task' => $taskId]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', 'inline; filename="'.$media->original_name.'"');
});

test('a missing pdf file is treated as not generated', function () {
    Storage::fake('local');
    [$user, $job] = reportPdfAvailabilityJob();
    $this->actingAs($user);

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $job->refresh()->load('taskTemplates');
    $media = Media::query()->find($job->taskTemplates->first()->pivot->report_media_id);
    Storage::disk('local')->delete($media->path);

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('hasPdf', false)
            ->where('reports.0.pdf_url', null));

    $this->get(route('job.report-pdf', ['job' => $job, 'task' => $job->taskTemplates->first()->id]))
        ->assertNotFound();
});

test('regenerating a report replaces the stored pdf', function () {
    Storage::fake('local');
    [$user, $job] = reportPdfAvailabilityJob();
    $this->actingAs($user);

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $job->refresh()->load('taskTemplates');
    $firstMediaId = $job->taskTemplates->first()->pivot->report_media_id;

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $job->refresh()->load('taskTemplates');
    $secondMediaId = $job->taskTemplates->first()->pivot->report_media_id;

    expect($secondMediaId)->not->toBe($firstMediaId)
        ->and(Media::query()->find($firstMediaId))->toBeNull()
        ->and(Media::query()->find($secondMediaId))->not->toBeNull();
});
