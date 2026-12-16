<?php

use Illuminate\Support\Facades\Http;
use Spatie\LaravelMobilePass\Builders\Google\OfferPassClass;
use Spatie\LaravelMobilePass\Tests\TestSupport\Google\GoogleFixtures;

beforeEach(function () {
    config()->set('mobile-pass.google.service_account_key_path', GoogleFixtures::serviceAccountPath());
    config()->set('mobile-pass.google.issuer_id', '3388');
    config()->set('mobile-pass.google.api_base_url', 'https://example.com/walletobjects/v1');
    cache()->put('mobile-pass.google.access-token', 'test-token', 3600);
});

it('computes the full id from issuer + suffix', function () {
    expect(OfferPassClass::make('summer-sale')->id())->toBe('3388.summer-sale');
});

it('saves the expected payload to Google', function () {
    Http::fake(['*/offerClass' => Http::response([], 200)]);

    OfferPassClass::make('summer-sale')
        ->setIssuerName('Spatie')
        ->setTitle('Summer Sale')
        ->setRedemptionChannel('ONLINE')
        ->setProvider('Spatie Shop')
        ->setDetails('50% off all packages')
        ->setFinePrint('Not combinable with other offers')
        ->setLogoUrl('https://cdn.example.com/logo.png')
        ->setBackgroundColor('#ff0000')
        ->save();

    Http::assertSent(function ($request) {
        expect($request['id'])->toBe('3388.summer-sale');
        expect($request['issuerName'])->toBe('Spatie');
        expect($request['title'])->toBe('Summer Sale');
        expect($request['localizedTitle']['defaultValue']['value'])->toBe('Summer Sale');
        expect($request['localizedTitle']['defaultValue']['language'])->toBe('en-US');
        expect($request['redemptionChannel'])->toBe('ONLINE');
        expect($request['provider'])->toBe('Spatie Shop');
        expect($request['localizedProvider']['defaultValue']['value'])->toBe('Spatie Shop');
        expect($request['details'])->toBe('50% off all packages');
        expect($request['localizedDetails']['defaultValue']['value'])->toBe('50% off all packages');
        expect($request['finePrint'])->toBe('Not combinable with other offers');
        expect($request['localizedFinePrint']['defaultValue']['value'])->toBe('Not combinable with other offers');
        expect($request['logo']['sourceUri']['uri'])->toBe('https://cdn.example.com/logo.png');
        expect($request['hexBackgroundColor'])->toBe('#ff0000');

        return true;
    });
});

it('retire() patches reviewStatus to REJECTED', function () {
    Http::fake(['*/offerClass/3388.summer-sale' => Http::response([], 200)]);

    OfferPassClass::make('summer-sale')->retire();

    Http::assertSent(fn ($request) => $request->method() === 'PATCH'
        && $request['reviewStatus'] === 'REJECTED'
    );
});

it('find() returns null on 404', function () {
    Http::fake(['*/offerClass/3388.missing' => Http::response([], 404)]);

    expect(OfferPassClass::find('missing'))->toBeNull();
});

it('all() returns a collection hydrated from resources', function () {
    Http::fake(['*/offerClass*' => Http::response([
        'resources' => [
            ['id' => '3388.a', 'title' => 'Offer A'],
            ['id' => '3388.b', 'title' => 'Offer B'],
        ],
    ], 200)]);

    $classes = OfferPassClass::all();

    expect($classes)->toHaveCount(2);
    expect($classes[0]->getTitle())->toBe('Offer A');
});

it('sends the hero image and hydrates it back through find()', function () {
    Http::fake([
        '*/offerClass/3388.spring' => Http::sequence()->push([
            'id' => '3388.spring',
            'title' => 'Spring Sale',
            'heroImage' => ['sourceUri' => ['uri' => 'https://cdn.example.com/existing-hero.png']],
        ])->push([]),
        '*/offerClass' => Http::sequence()->push([])->push([], 409),
    ]);

    OfferPassClass::make('spring')
        ->setTitle('Spring Sale')
        ->setHeroImageUrl('https://cdn.example.com/hero.png')
        ->save();

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request['heroImage']['sourceUri']['uri'] === 'https://cdn.example.com/hero.png'
    );

    OfferPassClass::find('spring')->save();

    Http::assertSent(fn ($request) => $request->method() === 'PATCH'
        && $request['heroImage'] === ['sourceUri' => ['uri' => 'https://cdn.example.com/existing-hero.png']]
    );
});
