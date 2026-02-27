<?php

use Abdasis\Duitku\Enums\PaymentStatus;
use Abdasis\Duitku\Models\Payment;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('can create a payment with polymorphic payable', function () {
    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'TEST-ORDER-001',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
    ]);

    expect($payment)
        ->toBeInstanceOf(Payment::class)
        ->merchant_order_id->toBe('TEST-ORDER-001')
        ->amount->toBe(100000);

    expect($payment->payable)->toBeInstanceOf(User::class);
    expect($payment->payable->id)->toBe($this->user->id);
});

it('casts status to PaymentStatus enum', function () {
    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'TEST-ORDER-002',
        'amount' => 50000,
        'status' => PaymentStatus::Pending,
    ]);

    expect($payment->status)->toBeInstanceOf(PaymentStatus::class);
    expect($payment->status)->toBe(PaymentStatus::Pending);
});

it('casts amount to integer', function () {
    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'TEST-ORDER-003',
        'amount' => '75000',
        'status' => PaymentStatus::Pending,
    ]);

    expect($payment->amount)->toBeInt()->toBe(75000);
});

it('casts metadata to array', function () {
    $meta = ['plan_id' => 5, 'coupon' => 'DISC10'];

    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'TEST-ORDER-004',
        'amount' => 100000,
        'status' => PaymentStatus::Pending,
        'metadata' => $meta,
    ]);

    expect($payment->fresh()->metadata)->toBe($meta);
});

it('returns correct status helper results', function (PaymentStatus $status, string $trueMethod) {
    $payment = Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'TEST-ORDER-'.uniqid(),
        'amount' => 10000,
        'status' => $status,
    ]);

    $helpers = ['isPending', 'isSuccess', 'isFailed', 'isExpired'];
    foreach ($helpers as $helper) {
        if ($helper === $trueMethod) {
            expect($payment->$helper())->toBeTrue();
        } else {
            expect($payment->$helper())->toBeFalse();
        }
    }
})->with([
    [PaymentStatus::Pending, 'isPending'],
    [PaymentStatus::Success, 'isSuccess'],
    [PaymentStatus::Failed, 'isFailed'],
    [PaymentStatus::Expired, 'isExpired'],
]);

it('filters with pending scope', function () {
    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'SCOPE-PENDING',
        'amount' => 10000,
        'status' => PaymentStatus::Pending,
    ]);

    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'SCOPE-SUCCESS',
        'amount' => 10000,
        'status' => PaymentStatus::Success,
    ]);

    expect(Payment::query()->pending()->count())->toBe(1);
    expect(Payment::query()->success()->count())->toBe(1);
});

it('filters with failed scope', function () {
    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'SCOPE-FAILED',
        'amount' => 10000,
        'status' => PaymentStatus::Failed,
    ]);

    expect(Payment::query()->failed()->count())->toBe(1);
});

it('uses configurable table name', function () {
    $payment = new Payment;

    expect($payment->getTable())->toBe(config('duitku.table_name', 'payments'));
});

it('enforces unique merchant_order_id', function () {
    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'UNIQUE-TEST-001',
        'amount' => 10000,
        'status' => PaymentStatus::Pending,
    ]);

    Payment::query()->create([
        'payable_type' => $this->user->getMorphClass(),
        'payable_id' => $this->user->id,
        'merchant_order_id' => 'UNIQUE-TEST-001',
        'amount' => 20000,
        'status' => PaymentStatus::Pending,
    ]);
})->throws(\Illuminate\Database\QueryException::class);
