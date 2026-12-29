<?php

use App\FieldJobTaskStatus;
use App\Jobs\GenerateFieldJobTaskReport;
use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Media;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * @return array{0: User, 1: FieldJob, 2: string}
 */
function completePdfJob(): array
{
    [$manager, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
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
        'name' => 'Complete form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize($definition),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Complete climb',
        'section_kinds' => ['site'],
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
        'po_number' => 'PO-22',
        'scope' => 'Inspect the tower',
        'status' => FieldJob::STATUS_CREATED,
    ]);
    $job->taskTemplates()->attach($task->id, [
        'form_version_id' => $version->id,
        'task_order' => 0,
    ]);
    $job->assignees()->attach($manager->id);

    return [$manager, $job, $textId];
}

test('the first saved answer records the started time', function () {
    [$user, $job, $textId] = completePdfJob();
    $this->actingAs($user);

    $this->putJson(route('job.answer', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
        'value' => ['text' => 'Power restored'],
    ])->assertOk();

    $started = $job->fresh()->started_at;
    expect($started)->not->toBeNull();

    $this->travel(5)->minutes();

    $this->putJson(route('job.answer', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
        'value' => ['text' => 'Still restored'],
    ])->assertOk();

    expect($job->fresh()->started_at?->equalTo($started))->toBeTrue();
});

test('completed marks the task completed and queues the report pdf', function () {
    Queue::fake();
    [$user, $job, $textId] = completePdfJob();
    $this->actingAs($user);

    $this->putJson(route('job.answer', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
        'value' => ['text' => 'Power restored'],
    ])->assertOk();

    $taskId = $job->taskTemplates()->first()->id;

    $this->post(route('job.complete', $job), ['task' => $taskId])
        ->assertRedirect(route('job.work', $job));

    $job->refresh()->load('taskTemplates');
    expect($job->taskTemplates->first()?->pivot?->status)->toBe(FieldJobTaskStatus::Completed)
        ->and($job->status)->toBe(FieldJob::STATUS_IN_PROGRESS);

    Queue::assertPushed(GenerateFieldJobTaskReport::class, fn (GenerateFieldJobTaskReport $queued): bool => $queued->fieldJob->is($job) && $queued->taskTemplateId === $taskId);
});

test('the queued report job stores a pdf from the format layout and answers', function () {
    Storage::fake('local');
    [$user, $job, $textId] = completePdfJob();
    $this->actingAs($user);

    $this->putJson(route('job.answer', $job), [
        'block_id' => $textId,
        'section_kind' => 'site',
        'value' => ['text' => 'Power restored'],
    ])->assertOk();

    $this->post(route('job.complete', $job), ['task' => $job->taskTemplates()->first()->id])
        ->assertRedirect(route('job.work', $job));

    $job->refresh()->load('taskTemplates');
    $mediaId = $job->taskTemplates->first()?->pivot?->report_media_id;
    $media = Media::query()->find($mediaId);

    expect($media)->not->toBeNull()
        ->and($media?->purpose)->toBe(Media::PURPOSE_REPORT)
        ->and($media?->mime)->toBe('application/pdf')
        ->and($media?->disk)->toBe(config('media.report_disk'))
        ->and(Storage::disk(config('media.report_disk'))->exists($media->path))->toBeTrue()
        ->and(str_starts_with((string) Storage::disk(config('media.report_disk'))->get($media->path), '%PDF'))->toBeTrue();

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('job.site.identifier', 'EL303')
            ->where('job.po_number', 'PO-22')
            ->where('job.scope', 'Inspect the tower')
            ->where('reports.0.chrome.site_id', 'EL303')
            ->where('reports.0.chrome.po_number', 'PO-22')
            ->where('reports.0.pdf_url', route('job.report-pdf', ['job' => $job, 'task' => $job->taskTemplates->first()->id])));

    $this->get(route('job.report-pdf', ['job' => $job, 'task' => $job->taskTemplates->first()->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('completing a task again keeps the existing pdf', function () {
    Storage::fake('local');
    [$user, $job] = completePdfJob();
    $this->actingAs($user);
    $taskId = $job->taskTemplates()->first()->id;

    $this->post(route('job.complete', $job), ['task' => $taskId])->assertRedirect();
    $job->refresh()->load('taskTemplates');
    $firstMediaId = $job->taskTemplates->first()->pivot->report_media_id;

    $this->post(route('job.complete', $job), ['task' => $taskId])->assertRedirect();
    $job->refresh()->load('taskTemplates');

    expect($job->taskTemplates->first()->pivot->report_media_id)->toBe($firstMediaId)
        ->and(Media::query()->whereKey($firstMediaId)->exists())->toBeTrue();
});

test('a technician who cannot fill the job cannot complete it', function () {
    [, $job] = completePdfJob();
    [$outsider] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['job.do']);
    $this->actingAs($outsider);

    $this->post(route('job.complete', $job), ['task' => $job->taskTemplates()->first()->id])->assertNotFound();
});
