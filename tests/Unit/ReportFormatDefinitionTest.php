<?php

use App\Support\ReportFormatDefinition;

test('an older report format keeps its header and skips the contents', function () {
    $normalized = ReportFormatDefinition::normalize([
        'header' => 'Hello',
        'footer' => 'End',
    ]);

    expect($normalized['header'])->toBe('Hello')
        ->and($normalized['footer'])->toBe('End')
        ->and($normalized['distinct_first_header'])->toBeFalse()
        ->and($normalized['first_page_header'])->toBe('')
        ->and($normalized['front_page_enabled'])->toBeFalse()
        ->and($normalized['front_page'])->toBe('')
        ->and($normalized['front_page_photo'])->toBeFalse()
        ->and($normalized['toc']['enabled'])->toBeFalse()
        ->and($normalized['toc']['title'])->toBe('Contents')
        ->and($normalized['toc']['show_page_numbers'])->toBeTrue()
        ->and($normalized['toc']['depth'])->toBe('section');
});

test('a report format keeps a different first header and contents choices', function () {
    $normalized = ReportFormatDefinition::normalize([
        'header' => 'Page {{page}} of {{pages}}',
        'first_page_header' => '{{title}}',
        'distinct_first_header' => true,
        'footer' => '{{generated_date}}',
        'toc' => [
            'enabled' => true,
            'title' => 'In this report',
            'show_page_numbers' => false,
            'depth' => 'instance',
        ],
    ]);

    expect($normalized['distinct_first_header'])->toBeTrue()
        ->and($normalized['first_page_header'])->toBe('{{title}}')
        ->and($normalized['toc']['enabled'])->toBeTrue()
        ->and($normalized['toc']['title'])->toBe('In this report')
        ->and($normalized['toc']['show_page_numbers'])->toBeFalse()
        ->and($normalized['toc']['depth'])->toBe('instance');
});

test('a formatted header is stored as written', function () {
    $html = '<p style="text-align: center"><strong>Report</strong> <span data-report-token="page"></span></p>';

    expect(ReportFormatDefinition::normalize(['header' => $html])['header'])->toBe($html);
});

test('a report format keeps a front page layout', function () {
    $normalized = ReportFormatDefinition::normalize([
        'front_page_enabled' => true,
        'front_page' => '<h1>Fault Recovery</h1>',
        'cover_title' => 'Fault Recovery',
    ]);

    expect($normalized['front_page_enabled'])->toBeTrue()
        ->and($normalized['front_page'])->toBe('<h1>Fault Recovery</h1>')
        ->and($normalized['cover_title'])->toBe('Fault Recovery');
});

test('an unknown contents depth falls back to sections', function () {
    $normalized = ReportFormatDefinition::normalize([
        'toc' => ['depth' => 'page'],
    ]);

    expect($normalized['toc']['depth'])->toBe('section');
});
