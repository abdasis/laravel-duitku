<?php

use Abdasis\Duitku\Client\DuitkuClient;
use Abdasis\Duitku\DuitkuService;
use Abdasis\Duitku\Facades\Duitku;

it('merges duitku config', function () {
    expect(config('duitku'))->toBeArray();
    expect(config('duitku'))->toHaveKeys([
        'merchant_code',
        'api_key',
        'sandbox',
        'expiry_period',
        'base_url',
        'route_prefix',
        'table_name',
    ]);
});

it('registers DuitkuClient as singleton', function () {
    $client1 = app(DuitkuClient::class);
    $client2 = app(DuitkuClient::class);

    expect($client1)->toBeInstanceOf(DuitkuClient::class);
    expect($client1)->toBe($client2);
});

it('registers DuitkuService as singleton', function () {
    $service1 = app(DuitkuService::class);
    $service2 = app(DuitkuService::class);

    expect($service1)->toBeInstanceOf(DuitkuService::class);
    expect($service1)->toBe($service2);
});

it('resolves the Duitku facade to DuitkuService', function () {
    expect(Duitku::getFacadeRoot())->toBeInstanceOf(DuitkuService::class);
});

it('registers the duitku callback route', function () {
    $route = app('router')->getRoutes()->getByName('duitku.callback');

    expect($route)->not->toBeNull();
    expect($route->uri())->toBe('duitku/callback');
});

it('uses configurable route prefix', function () {
    $route = app('router')->getRoutes()->getByName('duitku.callback');

    $prefix = config('duitku.route_prefix');

    expect($route->uri())->toStartWith($prefix);
});

it('has default table name set to payments', function () {
    expect(config('duitku.table_name'))->toBe('payments');
});

it('has default sandbox mode enabled', function () {
    expect(config('duitku.sandbox'))->toBeTrue();
});
