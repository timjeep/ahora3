<?php

use App\Models\Client;
use App\Support\ClientDateFormat;
use Carbon\Carbon;
use Tests\TestCase;

uses(TestCase::class);

test('client date formats fall back to the default pattern', function () {
    expect(ClientDateFormat::datePattern(null))->toBe('j M Y')
        ->and(ClientDateFormat::datePattern('not-a-format'))->toBe('j M Y')
        ->and(ClientDateFormat::datePattern('Y-m-d'))->toBe('Y-m-d');
});

test('an empty time format keeps the default clock and none means date only', function () {
    expect(ClientDateFormat::timePattern(null))->toBe('H:i')
        ->and(ClientDateFormat::timePattern(''))->toBe('H:i')
        ->and(ClientDateFormat::timePattern('none'))->toBe('none')
        ->and(ClientDateFormat::timePattern('g:i A'))->toBe('g:i A');
});

test('dates follow the client date and time choices', function () {
    $stamp = Carbon::parse('2026-12-05 16:40:00', 'UTC');
    $client = new Client([
        'date_format' => 'd/m/Y',
        'time_format' => 'g:i A',
    ]);

    expect(ClientDateFormat::format($stamp, $client, false))->toBe('05/12/2026')
        ->and(ClientDateFormat::format($stamp, $client))->toBe('05/12/2026 4:40 PM')
        ->and(ClientDateFormat::format($stamp, new Client(['date_format' => 'Y-m-d', 'time_format' => 'none'])))->toBe('2026-12-05')
        ->and(ClientDateFormat::label('d/m/Y', 'none'))->toBe('05/12/2026');
});
