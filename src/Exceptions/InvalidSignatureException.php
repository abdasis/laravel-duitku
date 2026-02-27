<?php

namespace Abdasis\Duitku\Exceptions;

use RuntimeException;

class InvalidSignatureException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Invalid Duitku callback signature.');
    }
}
