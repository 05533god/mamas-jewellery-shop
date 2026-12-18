<?php
/**
 * Paystack Payment Sandbox Integration Service
 * Supports both live Paystack Test API (when sk_test_... is configured in .env)
 * and local XAMPP Paystack Sandbox Simulation when offline or using demo keys.
 */

require_once __DIR__ . '/../../config/app.php';

function isLivePaystackTestKey(): bool
{
    $key = envVal('PAYSTACK_SECRET_KEY', '');
    return str_starts_with($key, 'sk_test_')
        && $key !== 'sk_test_sandbox_demo_key'
        && $key !== 'sk_test_your_paystack_secret_key_here';
}

function initializePaystackTransaction(string $email, float $amountGhs, string $reference, string $callbackUrl): array
{
    if (isLivePaystackTestKey() && function_exists('curl_init')) {
        $ch = curl_init('https://api.paystack.co/transaction/initialize');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . envVal('PAYSTACK_SECRET_KEY'),
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => json_encode([
                'email'        => $email,
                'amount'       => (int) round($amountGhs * 100), // pesewas
                'currency'     => 'GHS',
                'reference'    => $reference,
                'callback_url' => $callbackUrl,
            ]),
            CURLOPT_TIMEOUT        => 15,
        ]);
        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response !== false && $err === '') {
            $data = json_decode($response, true);
            if (!empty($data['status']) && !empty($data['data']['authorization_url'])) {
                return [
                    'ok'                => true,
                    'mode'              => 'paystack_api',
                    'authorization_url' => $data['data']['authorization_url'],
                ];
            }
        }
    }

    // Local Paystack Sandbox fallback (for offline XAMPP demonstration)
    $formattedAmount = number_format($amountGhs, 2, '.', '');
    $sig = hash_hmac('sha256', $reference . '|' . $formattedAmount, envVal('PAYSTACK_SECRET_KEY', 'sandbox_secret'));
    $sandboxUrl = url('api/payments/sandbox_checkout.php')
        . '?ref=' . urlencode($reference)
        . '&amount=' . urlencode($formattedAmount)
        . '&email=' . urlencode($email)
        . '&sig=' . urlencode($sig);

    return [
        'ok'                => true,
        'mode'              => 'local_sandbox',
        'authorization_url' => $sandboxUrl,
    ];
}

function verifyPaystackTransaction(string $reference, ?string $simStatus = null, ?string $simSig = null, ?string $amountStr = null): array
{
    if (isLivePaystackTestKey() && function_exists('curl_init') && $simStatus === null) {
        $ch = curl_init('https://api.paystack.co/transaction/verify/' . rawurlencode($reference));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . envVal('PAYSTACK_SECRET_KEY'),
            ],
            CURLOPT_TIMEOUT        => 15,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        if ($response !== false) {
            $data = json_decode($response, true);
            $paid = !empty($data['status']) && (($data['data']['status'] ?? '') === 'success');
            return [
                'verified' => $paid,
                'status'   => $paid ? 'success' : 'failed',
                'message'  => $data['data']['gateway_response'] ?? ($data['message'] ?? 'Paystack verification'),
                'amount'   => isset($data['data']['amount']) ? ((float) $data['data']['amount'] / 100) : null,
            ];
        }
    }

    // Verify signed local sandbox response
    $expectedSig = hash_hmac('sha256', $reference . '|' . ($amountStr ?? '0.00'), envVal('PAYSTACK_SECRET_KEY', 'sandbox_secret'));
    if ($simSig === null || !hash_equals($expectedSig, $simSig)) {
        return ['verified' => false, 'status' => 'failed', 'message' => 'Invalid sandbox signature', 'amount' => null];
    }

    if ($simStatus === 'success') {
        return [
            'verified' => true,
            'status'   => 'success',
            'message'  => 'Approved (Paystack Sandbox Test)',
            'amount'   => (float) $amountStr,
        ];
    }

    return [
        'verified' => false,
        'status'   => 'failed',
        'message'  => 'Declined by customer/issuer in Paystack Sandbox',
        'amount'   => (float) $amountStr,
    ];
}
