<?php

use Illuminate\Support\Facades\Http;
use Spatie\LaravelMobilePass\Builders\Google\LoyaltyPassClass;
use Spatie\LaravelMobilePass\Tests\TestSupport\Google\GoogleFixtures;

beforeEach(function () {
    config()->set('mobile-pass.google.service_account_key_path', GoogleFixtures::serviceAccountPath());
    config()->set('mobile-pass.google.issuer_id', '3388');
    config()->set('mobile-pass.google.api_base_url', 'https://example.com/walletobjects/v1');
    cache()->put('mobile-pass.google.access-token', 'test-token', 3600);
});

it('computes the full id from issuer + suffix', function () {
    expect(LoyaltyPassClass::make('spatie-club')->id())->toBe('3388.spatie-club');
});

it('saves the expected payload to Google', function () {
    Http::fake(['*/loyaltyClass' => Http::response([], 200)]);

    LoyaltyPassClass::make('spatie-club')
        ->setIssuerName('Spatie')
        ->setProgramName('Spatie Club')
        ->setProgramLogoUrl('https://cdn.example.com/logo.png')
        ->setRewardsTier('Gold')
        ->setRewardsTierLabel('Tier')
        ->setAccountNameLabel('Member')
        ->setAccountIdLabel('Membership ID')
        ->setBackgroundColor('#000000')
        ->save();

    Http::assertSent(function ($request) {
        expect($request['id'])->toBe('3388.spatie-club');
        expect($request['issuerName'])->toBe('Spatie');
        expect($request['programName'])->toBe('Spatie Club');
        expect($request['localizedProgramName']['defaultValue']['value'])->toBe('Spatie Club');
        expect($request['localizedProgramName']['defaultValue']['language'])->toBe('en-US');
        expect($request['programLogo']['sourceUri']['uri'])->toBe('https://cdn.example.com/logo.png');
        expect($request['rewardsTier'])->toBe('Gold');
        expect($request['localizedRewardsTier']['defaultValue']['value'])->toBe('Gold');
        expect($request['rewardsTierLabel'])->toBe('Tier');
        expect($request['localizedRewardsTierLabel']['defaultValue']['value'])->toBe('Tier');
        expect($request['accountNameLabel'])->toBe('Member');
        expect($request['localizedAccountNameLabel']['defaultValue']['value'])->toBe('Member');
        expect($request['accountIdLabel'])->toBe('Membership ID');
        expect($request['localizedAccountIdLabel']['defaultValue']['value'])->toBe('Membership ID');
        expect($request['hexBackgroundColor'])->toBe('#000000');

        return true;
    });
});

it('retire() patches reviewStatus to REJECTED', function () {
    Http::fake(['*/loyaltyClass/3388.spatie-club' => Http::response([], 200)]);

    LoyaltyPassClass::make('spatie-club')->retire();

    Http::assertSent(fn ($request) => $request->method() === 'PATCH'
        && $request['reviewStatus'] === 'REJECTED'
    );
});

it('find() returns null on 404', function () {
    Http::fake(['*/loyaltyClass/3388.missing' => Http::response([], 404)]);

    expect(LoyaltyPassClass::find('missing'))->toBeNull();
});

it('all() returns a collection hydrated from resources', function () {
    Http::fake(['*/loyaltyClass*' => Http::response([
        'resources' => [
            ['id' => '3388.a', 'programName' => 'Club A'],
            ['id' => '3388.b', 'programName' => 'Club B'],
        ],
    ], 200)]);

    $classes = LoyaltyPassClass::all();

    expect($classes)->toHaveCount(2);
    expect($classes[0]->getProgramName())->toBe('Club A');
});

it('sends the hero image and hydrates it back through find()', function () {
    Http::fake([
        '*/loyaltyClass/3388.rewards' => Http::sequence()->push([
            'id' => '3388.rewards',
            'programName' => 'Spatie Rewards',
            'heroImage' => ['sourceUri' => ['uri' => 'https://cdn.example.com/existing-hero.png']],
            'hexBackgroundColor' => '#123456',
        ])->push([]),
        '*/loyaltyClass' => Http::sequence()->push([])->push([], 409),
    ]);

    LoyaltyPassClass::make('rewards')
        ->setProgramName('Spatie Rewards')
        ->setHeroImageUrl('https://cdn.example.com/hero.png')
        ->save();

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request['heroImage']['sourceUri']['uri'] === 'https://cdn.example.com/hero.png'
    );

    LoyaltyPassClass::find('rewards')->save();

    Http::assertSent(fn ($request) => $request->method() === 'PATCH'
        && $request['heroImage'] === ['sourceUri' => ['uri' => 'https://cdn.example.com/existing-hero.png']]
        && $request['hexBackgroundColor'] === '#123456'
    );
});

it('omits heroImage when no hero image is set', function () {
    Http::fake(['*/loyaltyClass' => Http::response([], 200)]);

    LoyaltyPassClass::make('rewards')->setProgramName('Spatie Rewards')->save();

    Http::assertSent(fn ($request) => ! array_key_exists('heroImage', $request->data()));
});
