<?php

it('gives every menu item an english french and spanish label', function () {
    $menuKeys = [
        'login',
        'register',
        'dashboard',
        'admin',
        'organization',
        'users',
        'team',
        'roles',
        'sites',
        'clients',
        'contractors',
        'forms',
        'tasks',
        'task_builder',
        'report_formats',
        'jobs',
        'my_jobs',
        'invoices',
        'settings',
        'currencies',
        'media',
        'contact_us',
        'privacy_policy',
        'terms_of_service',
        'cookies_policy',
        'data_deletion_policy',
        'copyright',
        'logout',
        'profile',
        'security',
        'preferences',
        'preferences_description',
        'language',
        'theme',
        'units',
        'metric',
        'sae',
        'cookies',
        'cookies_all',
        'cookies_required',
        'cookies_banner',
        'cookies_learn_more',
    ];

    $catalogs = [];

    foreach (['en', 'fr', 'es'] as $locale) {
        $catalogs[$locale] = require dirname(__DIR__, 2)."/lang/{$locale}/nav.php";
    }

    $englishKeys = array_keys($catalogs['en']);

    foreach ($menuKeys as $key) {
        expect($englishKeys)->toContain($key);
    }

    foreach ($catalogs as $lines) {
        expect(array_keys($lines))->toEqualCanonicalizing($englishKeys);

        foreach ($lines as $key => $label) {
            expect($label)->toBeString()->not->toBeEmpty()
                ->and($label)->not->toBe($key);
        }

        expect($lines['jobs'])->not->toBe($lines['tasks'])
            ->and($lines['my_jobs'])->not->toBe($lines['jobs']);
    }
});
