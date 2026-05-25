<?php
// GCash API Configuration
// Note: These are sandbox/test credentials. Replace with live credentials when going to production.

define('GCASH_API_BASE_URL', 'https://sandbox.gcash.com/api/v1'); // Sandbox URL
define('GCASH_CLIENT_ID', 'YOUR_CLIENT_ID'); // Get from GCash Developer Portal
define('GCASH_CLIENT_SECRET', 'YOUR_CLIENT_SECRET'); // Get from GCash Developer Portal
define('GCASH_MERCHANT_ID', 'YOUR_MERCHANT_ID'); // Your merchant ID
define('GCASH_API_KEY', 'YOUR_API_KEY'); // Your API key

// For demo/testing purposes - simulated responses
define('GCASH_TEST_MODE', true); // Set to false for live

// Generate access token for GCash API
function get_gcash_access_token() {
    if (GCASH_TEST_MODE) {
        return 'test_access_token_' . time();
    }
    
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => GCASH_API_BASE_URL . '/oauth/token',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'client_id' => GCASH_CLIENT_ID,
            'client_secret' => GCASH_CLIENT_SECRET,
            'grant_type' => 'client_credentials'
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded']
    ]);
    
    $response = curl_exec($curl);
    curl_close($curl);
    
    $data = json_decode($response, true);
    return $data['access_token'] ?? null;
}

// Create GCash payment
function create_gcash_payment($order_id, $amount, $order_number, $customer_name, $customer_email) {
    if (GCASH_TEST_MODE) {
        // Simulate payment creation
        return [
            'success' => true,
            'payment_id' => 'PAY_' . time() . '_' . $order_id,
            'qr_code' => generate_test_qr_code($order_number, $amount),
            'reference_number' => 'REF' . date('Ymd') . rand(100000, 999999),
            'checkout_url' => null
        ];
    }
    
    $token = get_gcash_access_token();
    if (!$token) {
        return ['success' => false, 'message' => 'Failed to authenticate with GCash'];
    }
    
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => GCASH_API_BASE_URL . '/payments',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'amount' => $amount,
            'currency' => 'PHP',
            'description' => "Order #{$order_number} - HelmetShop",
            'reference_id' => 'ORDER_' . $order_id . '_' . time(),
            'customer' => [
                'name' => $customer_name,
                'email' => $customer_email
            ]
        ]),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'X-Merchant-Id: ' . GCASH_MERCHANT_ID
        ]
    ]);
    
    $response = curl_exec($curl);
    curl_close($curl);
    
    $data = json_decode($response, true);
    
    if (isset($data['id'])) {
        return [
            'success' => true,
            'payment_id' => $data['id'],
            'qr_code' => $data['qr_code'] ?? null,
            'reference_number' => $data['reference_number'] ?? null,
            'checkout_url' => $data['checkout_url'] ?? null
        ];
    }
    
    return ['success' => false, 'message' => $data['message'] ?? 'Payment creation failed'];
}

// Check payment status
function check_gcash_payment_status($payment_id) {
    if (GCASH_TEST_MODE) {
        // Simulate status check - random status for demo
        $statuses = ['pending', 'paid', 'pending'];
        return [
            'success' => true,
            'status' => $statuses[array_rand($statuses)],
            'amount' => null
        ];
    }
    
    $token = get_gcash_access_token();
    if (!$token) {
        return ['success' => false, 'status' => 'unknown'];
    }
    
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => GCASH_API_BASE_URL . '/payments/' . $payment_id,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json'
        ]
    ]);
    
    $response = curl_exec($curl);
    curl_close($curl);
    
    $data = json_decode($response, true);
    
    return [
        'success' => true,
        'status' => $data['status'] ?? 'pending',
        'amount' => $data['amount'] ?? null
    ];
}

// Generate test QR code (for demo purposes)
function generate_test_qr_code($order_number, $amount) {
    // This is just a placeholder - in production you'd use a QR code library
    return "data:image/png;base64," . base64_encode("GCASH:PAY:{$order_number}:{$amount}");
}
?>