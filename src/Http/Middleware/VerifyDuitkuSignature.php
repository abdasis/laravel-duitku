<?php

namespace Abdasis\Duitku\Http\Middleware;

use Abdasis\Duitku\Client\DuitkuClient;
use Abdasis\Duitku\Exceptions\InvalidSignatureException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyDuitkuSignature
{
    public function __construct(private readonly DuitkuClient $client) {}

    public function handle(Request $request, Closure $next): Response
    {
        $isValid = $this->client->verifyCallbackSignature(
            $request->input('merchantCode', ''),
            $request->input('amount', ''),
            $request->input('merchantOrderId', ''),
            $request->input('signature', ''),
        );

        if (! $isValid) {
            throw new InvalidSignatureException;
        }

        return $next($request);
    }
}
