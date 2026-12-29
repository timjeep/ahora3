<?php

it('translates every settings page into english french and spanish', function () {
    $catalogs = [];

    foreach (['en', 'fr', 'es'] as $locale) {
        $catalogs[$locale] = require dirname(__DIR__, 2)."/lang/{$locale}/settings.php";
    }

    $englishKeys = array_keys($catalogs['en']);

    foreach (['fr', 'es'] as $locale) {
        expect(array_keys($catalogs[$locale]))->toEqualCanonicalizing($englishKeys);
    }

    foreach ($catalogs as $lines) {
        foreach ($lines as $key => $label) {
            expect($label)->toBeString()->not->toBeEmpty()
                ->and($label)->not->toBe($key);
        }
    }

    expect($catalogs['en']['profile_title'])->toBe('Profile settings')
        ->and($catalogs['fr']['profile_title'])->toBe('Paramètres du profil')
        ->and($catalogs['es']['profile_title'])->toBe('Ajustes del perfil')
        ->and($catalogs['en']['security_title'])->toBe('Security settings')
        ->and($catalogs['fr']['light'])->toBe('Clair')
        ->and($catalogs['es']['dark'])->toBe('Oscuro');
});
