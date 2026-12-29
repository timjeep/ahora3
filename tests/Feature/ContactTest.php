<?php

use App\Mail\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'mail.contact.to' => 'support@example.com',
        'mail.contact.cc' => 'copy@example.com',
        'services.google.recaptcha_sitekey' => 'site-key',
        'services.google.recaptcha_secretkey' => 'secret-key',
    ]);
});

test('the contact page shows the form', function () {
    $this->get(route('policies.contact'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('policies/Contact')
            ->where('sent', false)
            ->where('recaptchaSiteKey', 'site-key'));
});

test('contact copy exists in english french and spanish', function () {
    $english = require lang_path('en/contact.php');
    $french = require lang_path('fr/contact.php');
    $spanish = require lang_path('es/contact.php');

    expect(array_keys($french))->toEqualCanonicalizing(array_keys($english))
        ->and(array_keys($spanish))->toEqualCanonicalizing(array_keys($english))
        ->and($french['title'])->toBe('Nous contacter')
        ->and($french['submit'])->toBe('Envoyer')
        ->and($spanish['title'])->toBe('Contáctanos')
        ->and($spanish['submit'])->toBe('Enviar');
});

test('contact errors follow the selected language', function (string $locale, array $errors) {
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response([
            'success' => true,
            'score' => 0.1,
        ]),
    ]);

    $this->from(route('policies.contact'))
        ->post(route('policies.contact.save', ['lang' => $locale]), [
            'email' => 'not-an-email',
            'grecaptcha_response' => 'token',
        ])
        ->assertRedirect(route('policies.contact'))
        ->assertSessionHasErrors($errors);
})->with([
    'french' => ['fr', [
        'name' => 'Indiquez votre nom.',
        'email' => 'Indiquez un e-mail valide.',
        'subject' => 'Indiquez un sujet.',
        'details' => 'Indiquez un message.',
        'grecaptcha_response' => 'La vérification reCAPTCHA a échoué.',
    ]],
    'spanish' => ['es', [
        'name' => 'Escribe tu nombre.',
        'email' => 'Escribe un correo electrónico válido.',
        'subject' => 'Escribe un asunto.',
        'details' => 'Escribe un mensaje.',
        'grecaptcha_response' => 'La verificación de reCAPTCHA falló.',
    ]],
]);

test('a guest message is mailed after recaptcha passes', function () {
    Mail::fake();
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response([
            'success' => true,
            'score' => 0.9,
        ]),
    ]);

    $this->post(route('policies.contact.save'), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'subject' => 'Need a hand',
        'details' => 'The report will not open.',
        'grecaptcha_response' => 'token',
    ])->assertRedirect(route('policies.contact'));

    Mail::assertSent(Contact::class, function (Contact $mail): bool {
        return $mail->senderName === 'Ada Lovelace'
            && $mail->senderEmail === 'ada@example.com'
            && $mail->subjectLine === 'Need a hand'
            && $mail->details === 'The report will not open.'
            && $mail->hasTo('support@example.com')
            && $mail->hasCc('copy@example.com')
            && $mail->hasReplyTo('ada@example.com');
    });

    $this->get(route('policies.contact'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('sent', true));
});

test('a signed in message uses the account name and email', function () {
    Mail::fake();
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response([
            'success' => true,
            'score' => 0.91,
        ]),
    ]);

    $user = User::factory()->create([
        'name' => 'Grace Hopper',
        'email' => 'grace@example.com',
    ]);

    $this->actingAs($user)
        ->post(route('policies.contact.save'), [
            'subject' => 'Account question',
            'details' => 'Please update my access.',
            'grecaptcha_response' => 'token',
        ])
        ->assertRedirect(route('policies.contact'));

    Mail::assertSent(Contact::class, function (Contact $mail): bool {
        return $mail->senderName === 'Grace Hopper'
            && $mail->senderEmail === 'grace@example.com';
    });
});

test('a low recaptcha score is rejected', function () {
    Mail::fake();
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response([
            'success' => true,
            'score' => 0.2,
        ]),
    ]);

    $this->from(route('policies.contact'))
        ->post(route('policies.contact.save'), [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'subject' => 'Need a hand',
            'details' => 'The report will not open.',
            'grecaptcha_response' => 'token',
        ])
        ->assertRedirect(route('policies.contact'))
        ->assertSessionHasErrors('grecaptcha_response');

    Mail::assertNothingSent();
});

test('a guest must include a name and email', function () {
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response([
            'success' => false,
        ]),
    ]);

    $this->from(route('policies.contact'))
        ->post(route('policies.contact.save'), [
            'subject' => 'Hello',
            'details' => 'Message',
            'grecaptcha_response' => 'token',
        ])
        ->assertRedirect(route('policies.contact'))
        ->assertSessionHasErrors(['name', 'email']);
});
