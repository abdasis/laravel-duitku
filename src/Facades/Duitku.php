<?php

namespace Abdasis\Duitku\Facades;

use Abdasis\Duitku\DuitkuService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Abdasis\Duitku\Models\Payment createPayment(\Illuminate\Database\Eloquent\Model $payable, array $data)
 * @method static \Abdasis\Duitku\Models\Payment createDirectPayment(\Illuminate\Database\Eloquent\Model $payable, array $data)
 * @method static array getPaymentMethods(int $amount)
 * @method static \Abdasis\Duitku\Models\Payment handleCallback(array $callbackData)
 * @method static \Abdasis\Duitku\Models\Payment checkStatus(\Abdasis\Duitku\Models\Payment $payment)
 *
 * @see \Abdasis\Duitku\DuitkuService
 */
class Duitku extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return DuitkuService::class;
    }
}
