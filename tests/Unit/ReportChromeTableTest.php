<?php

use App\Support\ReportChrome;

test('header tables keep borders cells and filled tokens', function () {
    $html = ReportChrome::html(
        '<table data-borders="on"><tbody><tr><th>Site Id</th><td><span data-report-token="site_id"></span></td></tr></tbody></table>',
        ['site_id' => 'EL303'],
    );

    expect($html)->toContain('<table')
        ->and($html)->toContain('data-borders="on"')
        ->and($html)->toContain('report-chrome-table')
        ->and($html)->toContain('Site Id')
        ->and($html)->toContain('EL303')
        ->and($html)->not->toContain('data-report-token');
});

test('chrome sanitizer drops scripts and keeps headings lists and rules', function () {
    $html = ReportChrome::html('<h1>Fault Recovery</h1><ul><li>Hatchet Bay</li></ul><hr><script>alert(1)</script><table data-borders="off"><tr><td colspan="2">EL303</td></tr></table>');

    expect($html)->toContain('<h1>Fault Recovery</h1>')
        ->and($html)->toContain('<li>Hatchet Bay</li>')
        ->and($html)->toContain('<hr>')
        ->and($html)->toContain('colspan="2"')
        ->and($html)->toContain('data-borders="off"')
        ->and($html)->not->toContain('<script')
        ->and($html)->not->toContain('alert(1)');
});
