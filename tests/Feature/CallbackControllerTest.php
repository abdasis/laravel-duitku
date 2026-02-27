<?php

use Abdasis\Duitku\Enums\PaymentStatus;
use Abdasis\Duitku\Events\PaymentSuccess;
use Abdasis\Duitku\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    config([
        'duitku.merchant_code' => 'TESTMERCHANT',
        'duitku.api_key' => 'testapikey123',
        'duitku.base_url' => 'https://api-sandbox.duitku.com',
    ]);

    $this->user = User::factory()->create();
});

it('registers the callback route as POST', function () {
    $route = app('router')->getRoutes()->getByName('duitku.callback');

    expect($route)->not->toBeNull();
    expect($route->methods())->toContain('POST');
    expect($route->uri())->toBe('duitku/callback');
});

it('processes a valid callback and returns success', function () {
    Event::fake([PaymentSuccess::class]);

    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'HTTP-CB-001',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    $signature = md5('TESTMERCHANT'.'100000'.'HTTP-CB-001'.'testapikey123');

    $response = $this->postJson(route('duitku.callback'), [
        'merchantOrderId' => 'HTTP-CB-001',
        'amount' => '100000',
        'merchantCode' => 'TESTMERCHANT',
        'resultCode' => '00',
        'signature' => $signature,
        'reference' => 'REF-HTTP-001',
        'paymentCode' => 'VA',
    ]);

    $response->assertOk();
    $response->assertJson(['success' => true]);

    $this->assertDatabaseHas('payments', [
        'merchant_order_id' => 'HTTP-CB-001',
        'status' => 'success',
        'reference' => 'REF-HTTP-001',
    ]);

    Event::assertDispatched(PaymentSuccess::class);
});

it('returns 403 on invalid callback signature', function () {
    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'HTTP-CB-BAD',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    $response = $this->postJson(route('duitku.callback'), [
        'merchantOrderId' => 'HTTP-CB-BAD',
        'amount' => '100000',
        'merchantCode' => 'TESTMERCHANT',
        'resultCode' => '00',
        'signature' => 'wrong-signature',
    ]);

    $response->assertStatus(403);
    $response->assertJson(['error' => 'Invalid signature']);

    $this->assertDatabaseHas('payments', [
        'merchant_order_id' => 'HTTP-CB-BAD',
        'status' => 'pending',
    ]);
});

it('does not accept GET requests to callback route', function () {
    $response = $this->getJson(route('duitku.callback'));

    $response->assertStatus(405);
});
