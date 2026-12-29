<?php

use App\Models\FieldJob;
use App\Models\Form;
use App\Models\Role;
use App\Models\Site;
use App\Services\JobReportPdf;
use App\Support\BrandAsset;
use App\Support\FormDefinition;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('client logos and icons are stored on the s3 brand disk', function () {
    config(['media.brand_disk' => 's3']);
    Storage::fake('s3');
    [$user, , $client] = makeOrganizationUser('client', ['client.edit']);
    $this->actingAs($user);

    $this->put(route('client.update'), [
        'name' => 'North Client',
        'logo' => UploadedFile::fake()->image('wordmark.png', 800, 200),
        'icon' => UploadedFile::fake()->image('mark.jpg', 512, 512),
    ])->assertRedirect(route('client.show'));

    $client->refresh();
    $logoKey = 'branding/clients/'.$client->id.'/logo.png';
    $iconKey = 'branding/clients/'.$client->id.'/icon.jpg';

    expect($client->logo)->toBe($logoKey)
        ->and($client->favicon)->toBe($iconKey)
        ->and($client->logoUrl())->toBe(Storage::disk('s3')->url($logoKey))
        ->and($client->faviconUrl())->toBe(Storage::disk('s3')->url($iconKey))
        ->and($client->logoUrl())->toContain($logoKey)
        ->and($client->faviconUrl())->toContain($iconKey);
    Storage::disk('s3')->assertExists($logoKey);
    Storage::disk('s3')->assertExists($iconKey);
});

test('existing local client brand files are copied to s3', function () {
    config(['media.brand_disk' => 's3']);
    Storage::fake('local');
    Storage::fake('s3');
    [, , $client] = makeOrganizationUser('client');
    $logoKey = 'branding/clients/'.$client->id.'/logo.png';
    $iconKey = 'branding/clients/'.$client->id.'/icon.png';
    Storage::disk('local')->put($logoKey, 'logo-bytes');
    Storage::disk('local')->put($iconKey, 'icon-bytes');

    expect(app(BrandAsset::class)->copyLocalFiles())->toBe(2);
    Storage::disk('s3')->assertExists($logoKey);
    Storage::disk('s3')->assertExists($iconKey);
    expect(Storage::disk('s3')->get($logoKey))->toBe('logo-bytes')
        ->and(Storage::disk('s3')->get($iconKey))->toBe('icon-bytes');
});

test('a report pdf embeds a client logo stored on s3', function () {
    config(['media.brand_disk' => 's3']);
    Storage::fake('s3');
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view',
    ]);
    $this->actingAs($user);

    $logo = UploadedFile::fake()->image('logo.png', 120, 40);
    $logoKey = app(BrandAsset::class)->store($logo, $client, 'logo');
    $client->forceFill(['logo' => $logoKey])->save();

    $format = $contractor->reportFormats()->create([
        'name' => 'Logo format',
        'definition' => ReportFormatDefinition::normalize([
            'header' => '<p>{{client_logo}}</p>',
            'front_page_enabled' => true,
            'front_page' => '<p>{{client_logo}}</p>',
        ]),
    ]);
    $form = $contractor->forms()->create([
        'name' => 'Logo form',
        'status' => Form::STATUS_DRAFT,
        'definition' => FormDefinition::normalize(FormDefinition::blank()),
    ]);
    $version = $form->publish();
    $task = $contractor->taskTemplates()->create([
        'form_id' => $form->id,
        'name' => 'Logo climb',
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

    expect($document['chrome']['client_logo'])->toStartWith('data:image/png;base64,')
        ->and($document['header_html'])->toContain('data:image/png;base64,')
        ->and($document['front_page_html'])->toContain('data:image/png;base64,');
});
