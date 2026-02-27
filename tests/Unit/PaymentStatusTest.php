<?php

use Abdasis\Duitku\Enums\PaymentStatus;

it('has exactly four cases', function () {
    expect(PaymentStatus::cases())->toHaveCount(4);
});

it('has correct backed values', function (PaymentStatus $status, string $value) {
    expect($status->value)->toBe($value);
})->with([
    [PaymentStatus::Pending, 'pending'],
    [PaymentStatus::Success, 'success'],
    [PaymentStatus::Failed, 'failed'],
    [PaymentStatus::Expired, 'expired'],
]);

it('returns Indonesian labels', function (PaymentStatus $status, string $label) {
    expect($status->label())->toBe($label);
})->with([
    [PaymentStatus::Pending, 'Menunggu Pembayaran'],
    [PaymentStatus::Success, 'Berhasil'],
    [PaymentStatus::Failed, 'Gagal'],
    [PaymentStatus::Expired, 'Kedaluarsa'],
]);

it('returns correct colors', function (PaymentStatus $status, string $color) {
    expect($status->color())->toBe($color);
})->with([
    [PaymentStatus::Pending, 'yellow'],
    [PaymentStatus::Success, 'green'],
    [PaymentStatus::Failed, 'red'],
    [PaymentStatus::Expired, 'gray'],
]);

it('can be created from string value', function () {
    expect(PaymentStatus::from('pending'))->toBe(PaymentStatus::Pending);
    expect(PaymentStatus::from('success'))->toBe(PaymentStatus::Success);
});

it('returns null for invalid tryFrom value', function () {
    expect(PaymentStatus::tryFrom('invalid'))->toBeNull();
});
