<?php

declare(strict_types=1);

/**
 * Magna Forms 0.4.0: public submissions are a captcha surface.
 *
 * Dark until a captcha plugin (Magna Defence) is enabled with a public key:
 * with core's NullCaptcha bound nothing changes, no widget renders and no
 * token is asked for. Once enabled, a submission without a valid Turnstile
 * token is refused like any other validation error, and the token is only
 * spent on a submission that is otherwise ready to store.
 *
 * Reuses the helpers in FormsTest.php (formsSetup, contactForm, formPage,
 * validPayload); Pest loads every file in the directory, so they are defined.
 */

use Illuminate\Support\Facades\Mail;
use Magna\Captcha\NullCaptcha;
use Magna\Captcha\Testing\FakeCaptcha;
use Magna\Contracts\CaptchaKeypair;
use Magna\Contracts\CaptchaProvider;
use Magna\Forms\FormSubmissionHandler;
use Magna\Forms\Models\Submission;
use Magna\Testing\PluginTestCase;

uses(PluginTestCase::class);

function fakeFormsCaptcha(): FakeCaptcha
{
    $fake = new FakeCaptcha;
    app()->instance(CaptchaProvider::class, $fake);

    return $fake;
}

it('declares public submissions as a Portal captcha surface Turnstile accepts as an action', function (): void {
    formsSetup();

    $surfaces = collect(app('magna.captcha.surfaces'))
        ->where('key', FormSubmissionHandler::CAPTCHA_SURFACE)
        ->values();

    expect($surfaces)->toHaveCount(1)
        ->and($surfaces[0]->keypair)->toBe(CaptchaKeypair::Portal)
        // The provider requires the token's action to equal the surface, and
        // Turnstile actions are letters, digits, '-' and '_', at most 32.
        ->and(preg_match('/^[A-Za-z0-9_-]{1,32}$/', $surfaces[0]->key))->toBe(1);
});

it('refuses a submission whose captcha fails, and stores nothing', function (): void {
    formsSetup();
    contactForm();
    Mail::fake();
    $fake = fakeFormsCaptcha()->shouldFail('invalid-input-response');
    $this->travel(3)->seconds();

    $this->postJson('/forms/contact', [...validPayload(), FormSubmissionHandler::CAPTCHA_FIELD => 'bad-token'])
        ->assertStatus(422)
        ->assertJsonPath('ok', false)
        ->assertJsonStructure(['errors' => [FormSubmissionHandler::CAPTCHA_FIELD]]);

    expect(Submission::query()->count())->toBe(0)
        ->and($fake->attempts())->toHaveCount(1)
        ->and($fake->attempts()[0]->surface)->toBe(FormSubmissionHandler::CAPTCHA_SURFACE);
    Mail::assertNothingSent();
});

it('refuses a submission with no token at all once captcha is on', function (): void {
    formsSetup();
    contactForm();
    fakeFormsCaptcha()->shouldFail('missing-input-response');
    $this->travel(3)->seconds();

    $this->from('/contact-us')->post('/forms/contact', validPayload())
        ->assertRedirect('/contact-us')
        ->assertSessionHasErrors(FormSubmissionHandler::CAPTCHA_FIELD);

    expect(Submission::query()->count())->toBe(0);
});

it('stores a submission whose captcha passes', function (): void {
    formsSetup();
    contactForm();
    Mail::fake();
    fakeFormsCaptcha()->shouldPass();
    $this->travel(3)->seconds();

    $this->postJson('/forms/contact', [...validPayload(), FormSubmissionHandler::CAPTCHA_FIELD => 'good-token'])
        ->assertOk()->assertJsonPath('ok', true);

    expect(Submission::query()->count())->toBe(1);
});

it('does not spend the token when the fields are invalid', function (): void {
    formsSetup();
    contactForm();
    $fake = fakeFormsCaptcha()->shouldPass();
    $this->travel(3)->seconds();

    $this->postJson('/forms/contact', [
        ...validPayload(),
        'fields' => ['email' => 'not-an-email'],
        FormSubmissionHandler::CAPTCHA_FIELD => 'good-token',
    ])->assertStatus(422);

    expect($fake->attempts())->toBe([]);
});

it('asks for no token while no captcha plugin is enabled', function (): void {
    formsSetup();
    contactForm();
    app()->instance(CaptchaProvider::class, new NullCaptcha);
    $this->travel(3)->seconds();

    $this->postJson('/forms/contact', validPayload())->assertOk()->assertJsonPath('ok', true);

    expect(Submission::query()->count())->toBe(1);
});

it('renders the Turnstile widget and its script only when captcha is on', function (): void {
    $author = formsSetup();
    contactForm();
    formPage($author, 'contact-us');

    app()->instance(CaptchaProvider::class, new NullCaptcha);
    $off = (string) $this->get('/contact-us')->assertOk()->getContent();
    expect($off)->not->toContain('cf-turnstile')
        ->and($off)->not->toContain('challenges.cloudflare.com');

    fakeFormsCaptcha()->shouldPass();
    // A different query string misses the guest page cache filled above.
    $on = (string) $this->get('/contact-us?captcha=on')->assertOk()->getContent();
    expect($on)->toContain('class="cf-turnstile"')
        ->and($on)->toContain('data-sitekey="fake-site-key"')
        ->and($on)->toContain('data-action="'.FormSubmissionHandler::CAPTCHA_SURFACE.'"')
        ->and(substr_count($on, 'challenges.cloudflare.com/turnstile/v0/api.js'))->toBe(1);
});

it('still swallows honeypot hits quietly with captcha on, without a provider call', function (): void {
    formsSetup();
    contactForm();
    $fake = fakeFormsCaptcha()->shouldFail();
    $this->travel(3)->seconds();

    $payload = validPayload();
    $payload[FormSubmissionHandler::HONEYPOT] = 'http://spam.example';
    $this->postJson('/forms/contact', $payload)->assertOk()->assertJsonPath('ok', true);

    expect(Submission::query()->count())->toBe(0)
        ->and($fake->attempts())->toBe([]);
});
