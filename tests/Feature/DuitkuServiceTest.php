<?php

use Abdasis\Duitku\DuitkuService;
use Abdasis\Duitku\Enums\PaymentStatus;
use Abdasis\Duitku\Events\PaymentExpired;
use Abdasis\Duitku\Events\PaymentFailed;
use Abdasis\Duitku\Events\PaymentSuccess;
use Abdasis\Duitku\Exceptions\InvalidSignatureException;
use Abdasis\Duitku\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'duitku.merchant_code' => 'TESTMERCHANT',
        'duitku.api_key' => 'testapikey123',
        'duitku.base_url' => 'https://api-sandbox.duitku.com',
        'duitku.expiry_period' => 60,
    ]);

    $this->user = User::factory()->create();
    $this->service = app(DuitkuService::class);
});

it('creates a POP payment and persists to database', function () {
    Http::fake([
        '*/api/merchant/createinvoice' => Http::response([
            'duitkuOrderId' => 'DK-POP-001',
            'paymentUrl' => 'https://sandbox.duitku.com/pay/pop001',
            'reference' => 'REF-POP-001',
        ]),
    ]);

    $payment = $this->service->createPayment($this->user, [
        'amount' => 150000,
        'product_details' => 'Langganan Premium',
        'customer_name' => 'John Doe',
        'customer_email' => 'john@example.com',
        'customer_phone' => '081234567890',
        'callback_url' => 'https://example.com/callback',
        'return_url' => 'https://example.com/return',
        'metadata' => ['plan_id' => 3],
    ]);

    expect($payment)
        ->toBeInstanceOf(Payment::class)
        ->amount->toBe(150000)
        ->product_details->toBe('Langganan Premium')
        ->status->toBe(PaymentStatus::Pending)
        ->duitku_order_id->toBe('DK-POP-001')
        ->payment_url->toBe('https://sandbox.duitku.com/pay/pop001');

    expect($payment->payable)->toBeInstanceOf(User::class);
    expect($payment->payable->id)->toBe($this->user->id);
    expect($payment->metadata)->toBe(['plan_id' => 3]);

    $this->assertDatabaseHas('payments', [
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'amount' => 150000,
        'duitku_order_id' => 'DK-POP-001',
    ]);
});

it('creates a direct payment (VA/QRIS)', function () {
    Http::fake([
        '*/webapi/api/merchant/v2/inquiry' => Http::response([
            'duitkuOrderId' => 'DK-DIRECT-001',
            'paymentUrl' => 'https://sandbox.duitku.com/pay/va',
            'reference' => 'REF-VA-001',
        ]),
    ]);

    $payment = $this->service->createDirectPayment($this->user, [
        'amount' => 200000,
        'payment_method' => 'VA',
        'product_details' => 'Langganan Gold',
        'customer_name' => 'Jane Doe',
        'customer_email' => 'jane@example.com',
        'callback_url' => 'https://example.com/callback',
        'return_url' => 'https://example.com/return',
    ]);

    expect($payment)
        ->payment_method->toBe('VA')
        ->amount->toBe(200000)
        ->duitku_order_id->toBe('DK-DIRECT-001');
});

it('generates unique merchant order IDs with DUITKU prefix', function () {
    Http::fake([
        '*/api/merchant/createinvoice' => Http::response([
            'duitkuOrderId' => 'DK-001',
            'paymentUrl' => 'https://sandbox.duitku.com/pay',
        ]),
    ]);

    $payment = $this->service->createPayment($this->user, [
        'amount' => 10000,
        'product_details' => 'Test',
        'customer_name' => 'Test User',
        'customer_email' => 'test@example.com',
        'callback_url' => 'https://example.com/callback',
        'return_url' => 'https://example.com/return',
    ]);

    expect($payment->merchant_order_id)->toStartWith('DUITKU-');
});

it('dispatches PaymentSuccess event on successful callback', function () {
    Event::fake([PaymentSuccess::class]);

    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'CB-SUCCESS-001',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    $signature = md5('TESTMERCHANT'.'100000'.'CB-SUCCESS-001'.'testapikey123');

    $result = $this->service->handleCallback([
        'merchantOrderId' => 'CB-SUCCESS-001',
        'amount' => '100000',
        'merchantCode' => 'TESTMERCHANT',
        'resultCode' => '00',
        'signature' => $signature,
        'reference' => 'REF-SUCCESS',
        'paymentCode' => 'VA',
    ]);

    expect($result->status)->toBe(PaymentStatus::Success);
    expect($result->reference)->toBe('REF-SUCCESS');
    expect($result->payment_method)->toBe('VA');
    expect($result->result_code)->toBe('00');

    Event::assertDispatched(PaymentSuccess::class, function ($event) use ($result) {
        return $event->payment->id === $result->id;
    });
});

it('dispatches PaymentFailed event on failed callback', function () {
    Event::fake([PaymentFailed::class]);

    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'CB-FAILED-001',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    $signature = md5('TESTMERCHANT'.'100000'.'CB-FAILED-001'.'testapikey123');

    $result = $this->service->handleCallback([
        'merchantOrderId' => 'CB-FAILED-001',
        'amount' => '100000',
        'merchantCode' => 'TESTMERCHANT',
        'resultCode' => '99',
        'signature' => $signature,
    ]);

    expect($result->status)->toBe(PaymentStatus::Failed);

    Event::assertDispatched(PaymentFailed::class);
});

it('dispatches PaymentExpired event on expired callback', function () {
    Event::fake([PaymentExpired::class]);

    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'CB-EXPIRED-001',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    $signature = md5('TESTMERCHANT'.'100000'.'CB-EXPIRED-001'.'testapikey123');

    $result = $this->service->handleCallback([
        'merchantOrderId' => 'CB-EXPIRED-001',
        'amount' => '100000',
        'merchantCode' => 'TESTMERCHANT',
        'resultCode' => '02',
        'signature' => $signature,
    ]);

    expect($result->status)->toBe(PaymentStatus::Expired);
    Event::assertDispatched(PaymentExpired::class);
});

it('throws InvalidSignatureException on bad callback signature', function () {
    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'CB-BADSIG-001',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    $this->service->handleCallback([
        'merchantOrderId' => 'CB-BADSIG-001',
        'amount' => '100000',
        'merchantCode' => 'TESTMERCHANT',
        'resultCode' => '00',
        'signature' => 'totally-wrong-signature',
    ]);
})->throws(InvalidSignatureException::class);

it('skips already processed payments on callback', function () {
    Event::fake([PaymentSuccess::class]);

    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'CB-ALREADY-001',
        'amount' => 100000,
        'status' => PaymentStatus::Success,
    ]);

    $signature = md5('TESTMERCHANT'.'100000'.'CB-ALREADY-001'.'testapikey123');

    $result = $this->service->handleCallback([
        'merchantOrderId' => 'CB-ALREADY-001',
        'amount' => '100000',
        'merchantCode' => 'TESTMERCHANT',
        'resultCode' => '00',
        'signature' => $signature,
    ]);

    expect($result->status)->toBe(PaymentStatus::Success);
    Event::assertNotDispatched(PaymentSuccess::class);
});

it('checks status and dispatches event on status change', function () {
    Event::fake([PaymentSuccess::class]);

    Http::fake([
        '*/webapi/api/merchant/transactionStatus' => Http::response([
            'merchantOrderId' => 'CHECK-001',
            'statusCode' => '00',
            'reference' => 'REF-CHECK',
        ]),
    ]);

    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'CHECK-001',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    $result = $this->service->checkStatus($payment);

    expect($result->status)->toBe(PaymentStatus::Success);
    expect($result->reference)->toBe('REF-CHECK');
    Event::assertDispatched(PaymentSuccess::class);
});

it('does not dispatch event when checkStatus returns same status', function () {
    Event::fake([PaymentSuccess::class]);

    Http::fake([
        '*/webapi/api/merchant/transactionStatus' => Http::response([
            'statusCode' => '01',
        ]),
    ]);

    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'CHECK-SAME-001',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    $result = $this->service->checkStatus($payment);

    expect($result->status)->toBe(PaymentStatus::Pending);
    Event::assertNotDispatched(PaymentSuccess::class);
});

it('proxies getPaymentMethods to the client', function () {
    Http::fake([
        '*/api/merchant/paymentmethod/getpaymentmethod' => Http::response([
            'paymentFee' => [
                ['paymentMethod' => 'VA', 'paymentName' => 'Virtual Account', 'totalFee' => 4000],
            ],
        ]),
    ]);

    $methods = $this->service->getPaymentMethods(100000);

    expect($methods)->toHaveCount(1);
    expect($methods[0]['paymentMethod'])->toBe('VA');
});
