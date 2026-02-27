<?php

namespace Abdasis\Duitku\Client;

use Abdasis\Duitku\Exceptions\DuitkuApiException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DuitkuClient
{
    private string $merchantCode;

    private string $apiKey;

    private string $baseUrl;

    private int $expiryPeriod;

    public function __construct()
    {
        $this->merchantCode = config('duitku.merchant_code');
        $this->apiKey = config('duitku.api_key');
        $this->baseUrl = config('duitku.base_url');
        $this->expiryPeriod = config('duitku.expiry_period', 60);
    }

    /**
     * Create a Duitku POP payment invoice (popup).
     *
     * @param  array{
     *     merchant_order_id: string,
     *     amount: int,
     *     product_details: string,
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone: string|null,
     *     callback_url: string,
     *     return_url: string,
     * } $data
     * @return array{duitkuOrderId: string, orderId: string, paymentUrl: string, reference: string}
     */
    public function createInvoice(array $data): array
    {
        $timestamp = round(microtime(true) * 1000);
        $signature = hash('sha256', $this->merchantCode.$timestamp.$this->apiKey);

        $payload = $this->buildPayload($data);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'x-duitku-signature' => $signature,
            'x-duitku-timestamp' => $timestamp,
            'x-duitku-merchantcode' => $this->merchantCode,
        ])->post("{$this->baseUrl}/api/merchant/createinvoice", $payload);

        if ($response->failed()) {
            Log::error('Duitku createInvoice failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new DuitkuApiException(
                'Gagal membuat invoice pembayaran: '.$response->json('message', 'Unknown error'),
                $response->status(),
                $response->body(),
            );
        }

        return $response->json();
    }

    /**
     * Request a direct transaction (VA, QRIS, retail outlet).
     *
     * @param  array{
     *     merchant_order_id: string,
     *     amount: int,
     *     payment_method: string,
     *     product_details: string,
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone: string|null,
     *     callback_url: string,
     *     return_url: string,
     * } $data
     */
    public function requestTransaction(array $data): array
    {
        $signature = md5($this->merchantCode.$data['merchant_order_id'].$data['amount'].$this->apiKey);

        $payload = $this->buildPayload($data);
        $payload['paymentMethod'] = $data['payment_method'];
        $payload['signature'] = $signature;
        $payload['merchantCode'] = $this->merchantCode;

        $response = Http::post("{$this->baseUrl}/webapi/api/merchant/v2/inquiry", $payload);

        if ($response->failed()) {
            Log::error('Duitku requestTransaction failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new DuitkuApiException(
                'Gagal membuat transaksi: '.$response->json('Message', 'Unknown error'),
                $response->status(),
                $response->body(),
            );
        }

        return $response->json();
    }

    /**
     * Get available payment methods for a given amount.
     */
    public function getPaymentMethods(int $amount): array
    {
        $timestamp = round(microtime(true) * 1000);
        $signature = hash('sha256', $this->merchantCode.$amount.$timestamp.$this->apiKey);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'x-duitku-signature' => $signature,
            'x-duitku-timestamp' => $timestamp,
            'x-duitku-merchantcode' => $this->merchantCode,
        ])->post("{$this->baseUrl}/api/merchant/paymentmethod/getpaymentmethod", [
            'paymentAmount' => $amount,
        ]);

        if ($response->failed()) {
            throw new DuitkuApiException(
                'Gagal mendapatkan metode pembayaran: '.$response->json('message', 'Unknown error'),
                $response->status(),
                $response->body(),
            );
        }

        return $response->json('paymentFee', []);
    }

    /**
     * Check transaction status.
     */
    public function checkTransaction(string $merchantOrderId): array
    {
        $signature = md5($this->merchantCode.$merchantOrderId.$this->apiKey);

        $response = Http::post("{$this->baseUrl}/webapi/api/merchant/transactionStatus", [
            'merchantCode' => $this->merchantCode,
            'merchantOrderId' => $merchantOrderId,
            'signature' => $signature,
        ]);

        if ($response->failed()) {
            throw new DuitkuApiException(
                'Gagal mengecek status transaksi: '.$response->json('Message', 'Unknown error'),
                $response->status(),
                $response->body(),
            );
        }

        return $response->json();
    }

    /**
     * Verify the callback signature from Duitku.
     */
    public function verifyCallbackSignature(string $merchantCode, string $amount, string $merchantOrderId, string $signature): bool
    {
        $expected = md5($merchantCode.$amount.$merchantOrderId.$this->apiKey);

        return hash_equals($expected, $signature);
    }

    /**
     * Build the common payload structure for Duitku API calls.
     */
    private function buildPayload(array $data): array
    {
        $nameParts = explode(' ', $data['customer_name'], 2);
        $firstName = $nameParts[0];
        $lastName = $nameParts[1] ?? '';
        $phone = $data['customer_phone'] ?? '';

        return [
            'paymentAmount' => $data['amount'],
            'merchantOrderId' => $data['merchant_order_id'],
            'productDetails' => $data['product_details'],
            'additionalParam' => '',
            'merchantUserInfo' => '',
            'customerVaName' => $data['customer_name'],
            'email' => $data['customer_email'],
            'phoneNumber' => $phone,
            'itemDetails' => [
                [
                    'name' => $data['product_details'],
                    'price' => $data['amount'],
                    'quantity' => 1,
                ],
            ],
            'customerDetail' => [
                'firstName' => $firstName,
                'lastName' => $lastName,
                'email' => $data['customer_email'],
                'phoneNumber' => $phone,
                'billingAddress' => [
                    'firstName' => $firstName,
                    'lastName' => $lastName,
                    'address' => 'Indonesia',
                    'city' => 'Jakarta',
                    'postalCode' => '10000',
                    'phone' => $phone,
                    'countryCode' => 'ID',
                ],
                'shippingAddress' => [
                    'firstName' => $firstName,
                    'lastName' => $lastName,
                    'address' => 'Indonesia',
                    'city' => 'Jakarta',
                    'postalCode' => '10000',
                    'phone' => $phone,
                    'countryCode' => 'ID',
                ],
            ],
            'callbackUrl' => $data['callback_url'],
            'returnUrl' => $data['return_url'],
            'expiryPeriod' => $this->expiryPeriod,
        ];
    }
}
