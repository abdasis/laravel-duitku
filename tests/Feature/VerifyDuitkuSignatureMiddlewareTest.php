<?php

use Abdasis\Duitku\Exceptions\InvalidSignatureException;
use Abdasis\Duitku\Http\Middleware\VerifyDuitkuSignature;
use Illuminate\Http\Request;

beforeEach(function () {
    config([
        'duitku.merchant_code' => 'TESTMERCHANT',
        'duitku.api_key' => 'testapikey123',
        'duitku.base_url' => 'https://api-sandbox.duitku.com',
    ]);
});

it('passes request with valid signature', function () {
    $signature = md5('TESTMERCHANT'.'100000'.'MDW-ORDER-001'.'testapikey123');

    $request = Request::create('/test', 'POST', [
        'merchantCode' => 'TESTMERCHANT',
        'amount' => '100000',
        'merchantOrderId' => 'MDW-ORDER-001',
        'signature' => $signature,
    ]);

    $middleware = app(VerifyDuitkuSignature::class);

    $response = $middleware->handle($request, fn () => response()->json(['ok' => true]));

    expect($response->getStatusCode())->toBe(200);
});

it('throws InvalidSignatureException with invalid signature', function () {
    $request = Request::create('/test', 'POST', [
        'merchantCode' => 'TESTMERCHANT',
        'amount' => '100000',
        'merchantOrderId' => 'MDW-ORDER-002',
        'signature' => 'bad-signature',
    ]);

    $middleware = app(VerifyDuitkuSignature::class);

    $middleware->handle($request, fn () => response()->json(['ok' => true]));
})->throws(InvalidSignatureException::class);

it('throws InvalidSignatureException when signature fields are missing', function () {
    $request = Request::create('/test', 'POST', []);

    $middleware = app(VerifyDuitkuSignature::class);

    $middleware->handle($request, fn () => response()->json(['ok' => true]));
})->throws(InvalidSignatureException::class);
