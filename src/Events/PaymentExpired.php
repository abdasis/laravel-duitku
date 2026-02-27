<?php

namespace Abdasis\Duitku\Events;

use Abdasis\Duitku\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentExpired
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Payment $payment) {}
}
