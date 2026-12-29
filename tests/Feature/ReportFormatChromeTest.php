<?php

use App\Models\ReportFormat;
use App\Models\Role;
use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('saving a report format keeps the first page header and contents', function () {
    [$user, $contractor] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, ['form.view', 'form.edit']);
    $contractor->forceFill(['logo' => 'https://cdn.example/contractor.png'])->save();
    $this->actingAs($user);

    $this->post(route('report-format.create'))->assertRedirect();
    $format = ReportFormat::query()->first();

    $this->put(route('report-format.update', $format), [
        'name' => 'Field report',
        'definition' => array_replace_recursive(ReportFormatDefinition::blank(), [
            'header' => 'Page {{page}} of {{pages}}',
            'first_page_header' => '{{title}}',
            'distinct_first_header' => true,
            'footer' => '{{generated_date}} · {{site_id}} · {{po_number}}',
            'toc' => [
                'enabled' => true,
                'title' => 'In this report',
                'show_page_numbers' => false,
                'depth' => 'instance',
            ],
        ]),
    ])->assertRedirect(route('report-format.edit', $format));

    $saved = $format->fresh()->chrome();

    expect($saved['header'])->toBe('Page {{page}} of {{pages}}')
        ->and($saved['distinct_first_header'])->toBeTrue()
        ->and($saved['first_page_header'])->toBe('{{title}}')
        ->and($saved['footer'])->toBe('{{generated_date}} · {{site_id}} · {{po_number}}')
        ->and($saved['toc']['enabled'])->toBeTrue()
        ->and($saved['toc']['title'])->toBe('In this report')
        ->and($saved['toc']['show_page_numbers'])->toBeFalse()
        ->and($saved['toc']['depth'])->toBe('instance');

    $this->get(route('report-format.edit', $format))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('report-format/Edit')
            ->where('format.definition.distinct_first_header', true)
            ->where('format.definition.toc.title', 'In this report')
            ->where('format.definition.toc.depth', 'instance')
            ->where('logos.contractor', 'https://cdn.example/contractor.png')
            ->where('logos.client', null));
});
