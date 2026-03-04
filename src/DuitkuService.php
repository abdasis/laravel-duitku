<?php

namespace Abdasis\Duitku;

use Abdasis\Duitku\Client\DuitkuClient;
use Abdasis\Duitku\Enums\PaymentStatus;
use Abdasis\Duitku\Events\PaymentExpired;
use Abdasis\Duitku\Events\PaymentFailed;
use Abdasis\Duitku\Events\PaymentSuccess;
use Abdasis\Duitku\Exceptions\InvalidSignatureException;
use Abdasis\Duitku\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DuitkuService
{
    public function __construct(private readonly DuitkuClient $client) {}

    /**
     * Create a POP (popup) payment.
     *
     * @param  array{
     *     amount: int,
     *     product_details: string,
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone?: string|null,
     *     callback_url: string,
     *     return_url: string,
     *     metadata?: array,
     * } $data
     */
    public function createPayment(Model $payable, array $data): Payment
    {
        $merchantOrderId = $this->generateOrderId();

        $payment = Payment::query()->create([
            'payable_type' => $payable->getMorphClass(),
            'payable_id' => $payable->getKey(),
            'merchant_order_id' => $merchantOrderId,
            'amount' => $data['amount'],
            'product_details' => $data['product_details'],
            'status' => PaymentStatus::Pending,
            'metadata' => $data['metadata'] ?? null,
        ]);

        $result = $this->client->createInvoice([
            'merchant_order_id' => $merchantOrderId,
            'amount' => $data['amount'],
            'product_details' => $data['product_details'],
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'],
            'customer_phone' => $data['customer_phone'] ?? '',
            'callback_url' => $data['callback_url'],
            'return_url' => $data['return_url'],
        ]);

        $payment->update([
            'duitku_order_id' => $result['duitkuOrderId'] ?? null,
            'payment_url' => $result['paymentUrl'],
            'reference' => $result['reference'] ?? null,
        ]);

        return $payment->fresh();
    }

    /**
     * Create a direct API payment (VA, QRIS, retail outlet).
     *
     * @param  array{
     *     amount: int,
     *     payment_method: string,
     *     product_details: string,
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone?: string|null,
     *     callback_url: string,
     *     return_url: string,
     *     metadata?: array,
     * } $data
     */
    public function createDirectPayment(Model $payable, array $data): Payment
    {
        $merchantOrderId = $this->generateOrderId();

        $payment = Payment::query()->create([
            'payable_type' => $payable->getMorphClass(),
            'payable_id' => $payable->getKey(),
            'merchant_order_id' => $merchantOrderId,
            'amount' => $data['amount'],
            'product_details' => $data['product_details'],
            'payment_method' => $data['payment_method'],
            'status' => PaymentStatus::Pending,
            'metadata' => $data['metadata'] ?? null,
        ]);

        $result = $this->client->requestTransaction([
            'merchant_order_id' => $merchantOrderId,
            'amount' => $data['amount'],
            'payment_method' => $data['payment_method'],
            'product_details' => $data['product_details'],
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'],
            'customer_phone' => $data['customer_phone'] ?? '',
            'callback_url' => $data['callback_url'],
            'return_url' => $data['return_url'],
        ]);

        $payment->update([
            'duitku_order_id' => $result['duitkuOrderId'] ?? null,
            'payment_url' => $result['paymentUrl'] ?? null,
            'reference' => $result['reference'] ?? null,
        ]);

        return $payment->fresh();
    }

    /**
     * Get available payment methods for a given amount.
     *
     * @return array<int, array{paymentMethod: string, paymentName: string, paymentImage: string, totalFee: int}>
     */
    public function getPaymentMethods(int $amount): array
    {
        return $this->client->getPaymentMethods($amount);
    }

    /**
     * Handle a callback from Duitku. Dispatches the appropriate event.
     *
     * @param  array{merchantOrderId: string, amount: string, merchantCode: string, resultCode: string, signature: string, reference?: string, paymentCode?: string}  $callbackData
     */
    public function handleCallback(array $callbackData): Payment
    {
        $isValid = $this->client->verifyCallbackSignature(
            $callbackData['merchantCode'],
            $callbackData['amount'],
            $callbackData['merchantOrderId'],
            $callbackData['signature'],
        );

        if (! $isValid) {
            throw new InvalidSignatureException;
        }

        $payment = Payment::query()
            ->where('merchant_order_id', $callbackData['merchantOrderId'])
            ->firstOrFail();

        if (! $payment->isPending()) {
            return $payment;
        }

        $status = match ($callbackData['resultCode']) {
            '00' => PaymentStatus::Success,
            '01' => PaymentStatus::Pending,
            '02' => PaymentStatus::Expired,
            default => PaymentStatus::Failed,
        };

        $adminFee = 0;
        if ($status === PaymentStatus::Success) {
            try {
                $transactionDetail = $this->client->checkTransaction($payment->merchant_order_id);
                $adminFee = (int) ($transactionDetail['fee'] ?? 0);
            } catch (\Throwable $e) {
                Log::warning('Duitku: failed to fetch fee from checkTransaction', [
                    'merchant_order_id' => $payment->merchant_order_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $payment->update([
            'status' => $status,
            'result_code' => $callbackData['resultCode'],
            'reference' => $callbackData['reference'] ?? $payment->reference,
            'payment_method' => $callbackData['paymentCode'] ?? $payment->payment_method,
            'admin_fee' => $adminFee,
        ]);

        $payment->refresh();

        match ($status) {
            PaymentStatus::Success => PaymentSuccess::dispatch($payment),
            PaymentStatus::Failed => PaymentFailed::dispatch($payment),
            PaymentStatus::Expired => PaymentExpired::dispatch($payment),
            default => null,
        };

        return $payment;
    }

    /**
     * Check the current status of a payment via Duitku API.
     */
    public function checkStatus(Payment $payment): Payment
    {
        $result = $this->client->checkTransaction($payment->merchant_order_id);

        $status = match ($result['statusCode'] ?? null) {
            '00' => PaymentStatus::Success,
            '01' => PaymentStatus::Pending,
            '02' => PaymentStatus::Expired,
            default => PaymentStatus::Failed,
        };

        if ($payment->status !== $status) {
            $payment->update([
                'status' => $status,
                'reference' => $result['reference'] ?? $payment->reference,
                'admin_fee' => (int) ($result['fee'] ?? $payment->admin_fee),
            ]);

            $payment->refresh();

            match ($status) {
                PaymentStatus::Success => PaymentSuccess::dispatch($payment),
                PaymentStatus::Failed => PaymentFailed::dispatch($payment),
                PaymentStatus::Expired => PaymentExpired::dispatch($payment),
                default => null,
            };
        }

        return $payment;
    }

    private function generateOrderId(): string
    {
        return 'DUITKU-'.strtoupper(Str::random(10)).'-'.time();
    }
}
