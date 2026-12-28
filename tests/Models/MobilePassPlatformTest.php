<?php

use Illuminate\Support\Facades\Http;
use Spatie\LaravelMobilePass\Builders\Apple\EventTicketPassBuilder;
use Spatie\LaravelMobilePass\Enums\Platform;
use Spatie\LaravelMobilePass\Models\MobilePass;
use Spatie\LaravelMobilePass\Support\Apple\PkPassReader;
use Spatie\LaravelMobilePass\Tests\TestSupport\Google\GoogleFixtures;

it('Apple expire sets voided and expirationDate, triggering APNs push', function () {
    Http::fake();

    $pass = MobilePass::factory()->hasRegistrations(1)->create([
        'platform' => Platform::Apple,
    ]);

    $pass->expire();

    expect($pass->fresh()->content['voided'])->toBeTrue();
    expect($pass->fresh()->content['expirationDate'])->not()->toBeNull();
    Http::assertSent(fn ($request) => $request->method() === 'POST');
});

it('keeps voided and expirationDate in the generated Apple pass, also after a later update', function () {
    Http::fake();

    $pass = EventTicketPassBuilder::make()
        ->setDescription('Example pass')
        ->setIconImage(getTestSupportPath('images/spatie-thumbnail.png'))
        ->addField('seat', '1A')
        ->save();

    $pass->expire();
    $pass->fresh()->updateField('seat', '2B');

    $reader = PkPassReader::fromString($pass->fresh()->generate());

    expect($reader->passProperty('voided'))->toBeTrue();
    expect($reader->passProperty('expirationDate'))->toBe('2025-01-01T00:00:00+00:00');
});

it('Google expire patches state=EXPIRED', function () {
    Http::fake(['*' => Http::response([], 200)]);
    config()->set('mobile-pass.google.api_base_url', 'https://example.com/walletobjects/v1');
    cache()->put('mobile-pass.google.access-token', 'test-token', 3600);

    $pass = MobilePass::factory()->create([
        'platform' => Platform::Google,
        'content' => [
            'googleClassType' => 'eventTicketClass',
            'googleObjectId' => '3388.john',
            'googleObjectPayload' => ['ticketHolderName' => 'Jane'],
        ],
    ]);

    $pass->expire();

    Http::assertSent(fn ($request) => $request->method() === 'PATCH'
        && $request['state'] === 'EXPIRED'
    );
    expect($pass->fresh()->expired_at)->not()->toBeNull();
});

it('Apple addToWalletUrl returns a signed download route', function () {
    $pass = MobilePass::factory()->create(['platform' => Platform::Apple]);

    $url = $pass->addToWalletUrl();

    expect($url)->toContain('/apple/'.$pass->id.'/download');
    expect($url)->toContain('signature=');
});

it('Google addToWalletUrl returns a pay.google.com save URL', function () {
    config()->set('mobile-pass.google.service_account_key_path', GoogleFixtures::serviceAccountPath());
    config()->set('mobile-pass.google.issuer_id', '3388');

    $pass = MobilePass::factory()->create([
        'platform' => Platform::Google,
        'content' => [
            'googleClassType' => 'eventTicketClass',
            'googleObjectId' => '3388.john',
        ],
    ]);

    $url = $pass->addToWalletUrl();

    expect($url)->toStartWith('https://pay.google.com/gp/v/save/');
});

it('isApple returns true for Apple passes and false for Google passes', function () {
    $apple = MobilePass::factory()->make(['platform' => Platform::Apple]);
    $google = MobilePass::factory()->make(['platform' => Platform::Google]);

    expect($apple->isApple())->toBeTrue();
    expect($google->isApple())->toBeFalse();
});

it('isGoogle returns true for Google passes and false for Apple passes', function () {
    $apple = MobilePass::factory()->make(['platform' => Platform::Apple]);
    $google = MobilePass::factory()->make(['platform' => Platform::Google]);

    expect($google->isGoogle())->toBeTrue();
    expect($apple->isGoogle())->toBeFalse();
});
