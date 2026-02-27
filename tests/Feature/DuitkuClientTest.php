<?php

use Abdasis\Duitku\Client\DuitkuClient;
use Abdasis\Duitku\Exceptions\DuitkuApiException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'duitku.merchant_code' => 'TESTMERCHANT',
        'duitku.api_key' => 'testapikey123',
        'duitku.base_url' => 'https://api-sandbox.duitku.com',
        'duitku.expiry_period' => 60,
    ]);

    $this->client = app(DuitkuClient::class);

    $this->invoiceData = [
        'merchant_order_id' => 'TEST-ORDER-001',
        'amount' => 100000,
        'product_details' => 'Test Product',
        'customer_name' => 'John Doe',
        'customer_email' => 'john@example.com',
        'customer_phone' => '081234567890',
        'callback_url' => 'https://example.com/callback',
        'return_url' => 'https://example.com/return',
    ];
});

it('creates an invoice successfully', function () {
    Http::fake([
        '*/api/merchant/createinvoice' => Http::response([
            'duitkuOrderId' => 'DK-12345',
            'orderId' => 'TEST-ORDER-001',
            'paymentUrl' => 'https://sandbox.duitku.com/pay/12345',
            'reference' => 'REF-001',
        ]),
    ]);

    $result = $this->client->createInvoice($this->invoiceData);

    expect($result)
        ->toHaveKey('duitkuOrderId', 'DK-12345')
        ->toHaveKey('paymentUrl', 'https://sandbox.duitku.com/pay/12345');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/api/merchant/createinvoice')
            && $request['paymentAmount'] === 100000
            && $request['merchantOrderId'] === 'TEST-ORDER-001'
            && $request->hasHeader('x-duitku-merchantcode', 'TESTMERCHANT');
    });
});

it('throws DuitkuApiException when createInvoice fails', function () {
    Http::fake([
        '*/api/merchant/createinvoice' => Http::response([
            'message' => 'Invalid merchant',
        ], 400),
    ]);

    $this->client->createInvoice($this->invoiceData);
})->throws(DuitkuApiException::class, 'Gagal membuat invoice pembayaran: Invalid merchant');

it('sends correct customer detail structure in invoice', function () {
    Http::fake([
        '*/api/merchant/createinvoice' => Http::response([
            'duitkuOrderId' => 'DK-123',
            'paymentUrl' => 'https://sandbox.duitku.com/pay',
        ]),
    ]);

    $this->client->createInvoice($this->invoiceData);

    Http::assertSent(function ($request) {
        $detail = $request['customerDetail'];

        return $detail['firstName'] === 'John'
            && $detail['lastName'] === 'Doe'
            && $detail['email'] === 'john@example.com'
            && $detail['billingAddress']['countryCode'] === 'ID';
    });
});

it('handles single-name customers without error', function () {
    Http::fake([
        '*/api/merchant/createinvoice' => Http::response([
            'duitkuOrderId' => 'DK-123',
            'paymentUrl' => 'https://sandbox.duitku.com/pay',
        ]),
    ]);

    $data = $this->invoiceData;
    $data['customer_name'] = 'Soekarno';

    $this->client->createInvoice($data);

    Http::assertSent(function ($request) {
        return $request['customerDetail']['firstName'] === 'Soekarno'
            && $request['customerDetail']['lastName'] === '';
    });
});

it('requests a direct transaction successfully', function () {
    Http::fake([
        '*/webapi/api/merchant/v2/inquiry' => Http::response([
            'duitkuOrderId' => 'DK-DIRECT-001',
            'paymentUrl' => 'https://sandbox.duitku.com/pay/direct',
            'reference' => 'REF-DIRECT',
        ]),
    ]);

    $data = array_merge($this->invoiceData, ['payment_method' => 'VA']);

    $result = $this->client->requestTransaction($data);

    expect($result)->toHaveKey('duitkuOrderId', 'DK-DIRECT-001');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/webapi/api/merchant/v2/inquiry')
            && $request['paymentMethod'] === 'VA'
            && $request['merchantCode'] === 'TESTMERCHANT'
            && isset($request['signature']);
    });
});

it('throws DuitkuApiException when requestTransaction fails', function () {
    Http::fake([
        '*/webapi/api/merchant/v2/inquiry' => Http::response([
            'Message' => 'Payment method not available',
        ], 500),
    ]);

    $data = array_merge($this->invoiceData, ['payment_method' => 'INVALID']);

    $this->client->requestTransaction($data);
})->throws(DuitkuApiException::class, 'Gagal membuat transaksi');

it('gets payment methods successfully', function () {
    Http::fake([
        '*/api/merchant/paymentmethod/getpaymentmethod' => Http::response([
            'paymentFee' => [
                ['paymentMethod' => 'VA', 'paymentName' => 'Virtual Account', 'totalFee' => 4000],
                ['paymentMethod' => 'QR', 'paymentName' => 'QRIS', 'totalFee' => 1500],
            ],
        ]),
    ]);

    $methods = $this->client->getPaymentMethods(100000);

    expect($methods)->toHaveCount(2);
    expect($methods[0]['paymentMethod'])->toBe('VA');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/getpaymentmethod')
            && $request['paymentAmount'] === 100000;
    });
});

it('throws DuitkuApiException when getPaymentMethods fails', function () {
    Http::fake([
        '*/api/merchant/paymentmethod/getpaymentmethod' => Http::response([
            'message' => 'Unauthorized',
        ], 401),
    ]);

    $this->client->getPaymentMethods(100000);
})->throws(DuitkuApiException::class, 'Gagal mendapatkan metode pembayaran');

it('checks transaction status successfully', function () {
    Http::fake([
        '*/webapi/api/merchant/transactionStatus' => Http::response([
            'merchantOrderId' => 'TEST-ORDER-001',
            'statusCode' => '00',
            'statusMessage' => 'SUCCESS',
            'reference' => 'REF-001',
        ]),
    ]);

    $result = $this->client->checkTransaction('TEST-ORDER-001');

    expect($result)
        ->toHaveKey('statusCode', '00')
        ->toHaveKey('reference', 'REF-001');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/transactionStatus')
            && $request['merchantCode'] === 'TESTMERCHANT'
            && $request['merchantOrderId'] === 'TEST-ORDER-001'
            && isset($request['signature']);
    });
});

it('throws DuitkuApiException when checkTransaction fails', function () {
    Http::fake([
        '*/webapi/api/merchant/transactionStatus' => Http::response([
            'Message' => 'Transaction not found',
        ], 404),
    ]);

    $this->client->checkTransaction('NONEXISTENT');
})->throws(DuitkuApiException::class, 'Gagal mengecek status transaksi');

it('verifies a valid callback signature', function () {
    $merchantCode = 'TESTMERCHANT';
    $amount = '100000';
    $orderId = 'TEST-ORDER-001';
    $apiKey = 'testapikey123';

    $validSignature = md5($merchantCode.$amount.$orderId.$apiKey);

    expect($this->client->verifyCallbackSignature($merchantCode, $amount, $orderId, $validSignature))
        ->toBeTrue();
});

it('rejects an invalid callback signature', function () {
    expect($this->client->verifyCallbackSignature('TESTMERCHANT', '100000', 'TEST-ORDER-001', 'invalidsignature'))
        ->toBeFalse();
});

it('generates correct MD5 signature for requestTransaction', function () {
    Http::fake([
        '*/webapi/api/merchant/v2/inquiry' => Http::response([
            'duitkuOrderId' => 'DK-SIG-TEST',
            'paymentUrl' => 'https://test.com',
        ]),
    ]);

    $data = array_merge($this->invoiceData, ['payment_method' => 'VA']);

    $this->client->requestTransaction($data);

    $expectedSignature = md5('TESTMERCHANT'.'TEST-ORDER-001'.'100000'.'testapikey123');

    Http::assertSent(function ($request) use ($expectedSignature) {
        return $request['signature'] === $expectedSignature;
    });
});
