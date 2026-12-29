<?php

it('translates every auth page into english french and spanish', function () {
    $catalogs = [];

    foreach (['en', 'fr', 'es'] as $locale) {
        $catalogs[$locale] = require dirname(__DIR__, 2)."/lang/{$locale}/auth.php";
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

    expect($catalogs['en']['login_title'])->toBe('Log in to your account')
        ->and($catalogs['fr']['login_title'])->toBe('Connectez-vous à votre compte')
        ->and($catalogs['es']['login_title'])->toBe('Iniciar sesión en tu cuenta')
        ->and($catalogs['en']['register_title'])->toBe('Create an account')
        ->and($catalogs['fr']['register_title'])->toBe('Créer un compte')
        ->and($catalogs['es']['register_title'])->toBe('Crear una cuenta')
        ->and($catalogs['en']['forgot_password_title'])->toBe('Forgot password')
        ->and($catalogs['fr']['forgot_password_title'])->toBe('Mot de passe oublié')
        ->and($catalogs['es']['forgot_password_title'])->toBe('¿Olvidaste tu contraseña?')
        ->and($catalogs['en']['invited_to'])->toContain(':invitable')
        ->and($catalogs['fr']['invited_to'])->toContain(':invitable')
        ->and($catalogs['es']['invited_to'])->toContain(':invitable')
        ->and($catalogs['es']['organization'])->toBe('Organización');
});
