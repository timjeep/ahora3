<?php

use App\Support\ReportChrome;

test('header tokens include site and job fields', function () {
    $html = ReportChrome::html('{{site_id}} {{site_name}} {{site_coordinates}} {{started}} {{completed}} {{po_number}} {{scope}}', [
        'site_id' => 'EL303',
        'site_name' => 'Hatchet Bay',
        'site_coordinates' => '25.123456, -76.123456',
        'started' => '5 Dec 2026',
        'completed' => '5 Dec 2026',
        'po_number' => 'PO-22',
        'scope' => 'Inspect the tower',
    ]);

    expect($html)->toContain('EL303')
        ->and($html)->toContain('Hatchet Bay')
        ->and($html)->toContain('25.123456, -76.123456')
        ->and($html)->toContain('5 Dec 2026')
        ->and($html)->toContain('PO-22')
        ->and($html)->toContain('Inspect the tower');
});

test('stored editor tokens are filled from the same values', function () {
    $html = ReportChrome::html('<p><span data-report-token="site_id"></span></p>', [
        'site_id' => 'EL303',
    ]);

    expect($html)->toContain('EL303');
});

test('a task token is the task name', function () {
    $html = ReportChrome::html('{{task}} <span data-report-token="task"></span>', [
        'task' => 'Fault Recovery',
    ]);

    expect($html)->toContain('Fault Recovery')
        ->and(substr_count($html, 'Fault Recovery'))->toBe(2)
        ->and($html)->not->toContain('data-report-token');
});

test('a sized front page token keeps its font size', function () {
    $html = ReportChrome::html('<p style="text-align: center"><span style="font-size: 1.5rem"><span data-report-token="task"></span></span></p>', [
        'task' => 'Fault Recovery',
    ]);

    expect($html)->toContain('font-size: 1.5rem')
        ->and($html)->toContain('Fault Recovery')
        ->and($html)->toContain('text-align: center');
});

test('the site token is not recognized and site name still fills', function () {
    $html = ReportChrome::html('{{site}} {{site_name}}', [
        'site_name' => 'Hatchet Bay',
    ]);

    expect($html)->toContain('{{site}}')
        ->and($html)->toContain('Hatchet Bay')
        ->and($html)->not->toContain('data-report-token');
});

test('the cover title token fills from the cover title field', function () {
    $html = ReportChrome::html('{{cover_title}} {{task}}', [
        'cover_title' => 'Tower inspection',
        'task' => 'Fault Recovery',
    ]);

    expect($html)->toContain('Tower inspection')
        ->and($html)->toContain('Fault Recovery')
        ->and($html)->not->toContain('data-report-token');
});

test('the generated date and generated date time tokens fill separately', function () {
    $html = ReportChrome::html('{{generated_date}} {{generated_date_time}}', [
        'generated_date' => '5 Dec 2026',
        'generated_date_time' => '5 Dec 2026 16:40',
    ]);

    expect($html)->toContain('5 Dec 2026')
        ->and($html)->toContain('5 Dec 2026 16:40');
});

test('empty paragraphs keep a blank line for vertical spacing', function () {
    $html = ReportChrome::html('<p style="text-align: center"></p><p style="text-align: center"><span data-report-token="task"></span></p><p style="text-align: center"></p>', [
        'task' => 'Fault Recovery',
    ]);

    expect($html)->toContain('Fault Recovery')
        ->and(substr_count($html, "\u{00A0}"))->toBe(2);
});

test('plain header text still becomes paragraphs', function () {
    $html = ReportChrome::html("Tower inspection\nEL303");

    expect($html)->toContain('<p>Tower inspection</p>')
        ->and($html)->toContain('<p>EL303</p>');
});
