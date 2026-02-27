<?php

namespace Abdasis\Duitku\Http\Controllers;

use Abdasis\Duitku\DuitkuService;
use Abdasis\Duitku\Exceptions\InvalidSignatureException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

class DuitkuCallbackController extends Controller
{
    public function __invoke(Request $request, DuitkuService $duitkuService): JsonResponse
    {
        try {
            $payment = $duitkuService->handleCallback($request->all());

            Log::info('Duitku callback processed', [
                'merchant_order_id' => $payment->merchant_order_id,
                'status' => $payment->status->value,
            ]);

            return response()->json(['success' => true]);
        } catch (InvalidSignatureException $e) {
            Log::warning('Duitku callback invalid signature', [
                'ip' => $request->ip(),
                'data' => $request->all(),
            ]);

            return response()->json(['error' => 'Invalid signature'], 403);
        }
    }
}
