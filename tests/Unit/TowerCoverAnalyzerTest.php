<?php

use App\Services\BedrockRuntime;
use App\Services\TowerCoverAnalyzer;

test('nova json is parsed from a fenced model reply', function () {
    $analyzer = new TowerCoverAnalyzer(Mockery::mock(BedrockRuntime::class));

    $parsed = $analyzer->parse(<<<'JSON'
Here is the tower:
```json
{"found":true,"bbox":[120,40,310,960],"tilt_degrees":4.5}
```
JSON);

    expect($parsed)->not->toBeNull()
        ->and($parsed['found'])->toBeTrue()
        ->and($parsed['bbox']['x'])->toEqualWithDelta(0.12, 0.0001)
        ->and($parsed['bbox']['y'])->toEqualWithDelta(0.04, 0.0001)
        ->and($parsed['bbox']['w'])->toEqualWithDelta(0.19, 0.0001)
        ->and($parsed['bbox']['h'])->toEqualWithDelta(0.92, 0.0001)
        ->and($parsed['tilt_degrees'])->toBe(4.5);
});

test('a missing tower is treated as not found', function () {
    $analyzer = new TowerCoverAnalyzer(Mockery::mock(BedrockRuntime::class));

    expect($analyzer->parse('{"found":false}'))->toMatchArray([
        'found' => false,
        'bbox' => null,
        'tilt_degrees' => 0.0,
    ]);
});

test('analysis is skipped when bedrock is disabled', function () {
    $bedrock = Mockery::mock(BedrockRuntime::class);
    $bedrock->shouldReceive('enabled')->once()->andReturn(false);
    $bedrock->shouldReceive('converseImage')->never();

    $result = (new TowerCoverAnalyzer($bedrock))->analyze('not-an-image');

    expect($result['found'])->toBeFalse();
});
