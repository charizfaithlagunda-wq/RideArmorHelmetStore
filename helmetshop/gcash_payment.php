<?php
session_start();
require_once 'db.php';
require_once 'api/gcash_config.php';

if (!isset($_SESSION['pending_payment'])) {
    header("Location: index.php");
    exit();
}

$payment = $_SESSION['pending_payment'];

// Check payment status via API (for demo, manual verification)
$payment_status = 'pending';
$status_message = '';

// Handle manual payment verification (simulating GCash webhook)
if (isset($_GET['verify']) && isset($_GET['order_id'])) {
    $order_id = intval($_GET['order_id']);
    
    // In production, this would be handled by GCash webhook
    // For demo, we'll simulate verification
    $stmt = $conn->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'processing', 
                            gcash_payment_status = 'paid', payment_verified_at = NOW() 
                            WHERE order_id = ?");
    $stmt->bind_param("i", $order_id);
    
    if ($stmt->execute()) {
        // Add notification
        add_notification($_SESSION['user_id'], 'Payment Confirmed', 
                        "Your GCash payment for order #{$payment['order_number']} has been confirmed.");
        
        unset($_SESSION['pending_payment']);
        header("Location: payment_success.php?order=" . $payment['order_number']);
        exit();
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GCash Payment - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .payment-container {
            max-width: 500px;
            margin: 50px auto;
        }
        .qr-placeholder {
            background: white;
            border: 2px dashed #0078ff;
            border-radius: 20px;
            padding: 30px;
            text-align: center;
        }
        .qr-code {
            width: 200px;
            height: 200px;
            background: linear-gradient(45deg, #0078ff, #00a3ff);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
            border-radius: 20px;
            color: white;
            font-size: 48px;
        }
        .payment-details {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
        }
        .copy-btn {
            cursor: pointer;
        }
        .copy-btn:hover {
            opacity: 0.8;
        }
    </style>
</head>
<body class="bg-light">

<div class="container">
    <div class="payment-container">
        <!-- Header -->
        <div class="text-center mb-4">
            <i class="bi bi-qr-code-scan display-1 text-primary"></i>
            <h2 class="mt-2">GCash Payment</h2>
            <p class="text-muted">Scan QR code or use reference number</p>
        </div>
        
        <!-- QR Code -->
        <div class="qr-placeholder">
            <div class="qr-code">
                <i class="bi bi-phone"></i>
            </div>
            <p class="mt-3 mb-0">Scan with GCash App</p>
            <small class="text-muted">Open GCash → Pay QR → Scan this code</small>
        </div>
        
        <!-- Payment Details -->
        <div class="payment-details">
            <h5 class="mb-3">Payment Details</h5>
            
            <div class="row mb-2">
                <div class="col-6">Order Number:</div>
                <div class="col-6 fw-bold">#<?= htmlspecialchars($payment['order_number']) ?></div>
            </div>
            
            <div class="row mb-2">
                <div class="col-6">Amount to Pay:</div>
                <div class="col-6 fw-bold text-primary fs-5">₱<?= number_format($payment['amount'], 2) ?></div>
            </div>
            
            <div class="row mb-2">
                <div class="col-6">Reference Number:</div>
                <div class="col-6">
                    <code id="referenceNumber"><?= htmlspecialchars($payment['reference_number']) ?></code>
                    <i class="bi bi-clipboard copy-btn ms-2" onclick="copyReference()" title="Copy"></i>
                </div>
            </div>
            
            <hr>
            
            <div class="alert alert-warning">
                <i class="bi bi-clock-history"></i>
                <strong>Important:</strong> Complete payment within 2 hours. After payment, click the button below to confirm.
            </div>
            
            <!-- Manual verification for demo -->
            <div class="text-center">
                <p class="text-muted small">After completing payment in GCash:</p>
                <a href="?verify=1&order_id=<?= $payment['order_id'] ?>" 
                   class="btn btn-success w-100"
                   onclick="return confirm('Have you completed the payment in GCash?')">
                    <i class="bi bi-check-circle"></i> I Have Completed Payment
                </a>
            </div>
            
            <div class="text-center mt-3">
                <a href="index.php" class="text-muted">Cancel and return to shop</a>
            </div>
        </div>
        
        <!-- Instructions -->
        <div class="mt-4">
            <h6>How to pay via GCash:</h6>
            <ol class="small">
                <li>Open the GCash app on your mobile phone</li>
                <li>Tap "Pay QR" on the home screen</li>
                <li>Scan the QR code above</li>
                <li>Enter the amount: ₱<?= number_format($payment['amount'], 2) ?></li>
                <li>Confirm payment with your MPIN</li>
                <li>Click "I Have Completed Payment" button after success</li>
            </ol>
        </div>
    </div>
</div>

<script>
function copyReference() {
    const ref = document.getElementById('referenceNumber').innerText;
    navigator.clipboard.writeText(ref).then(() => {
        alert('Reference number copied!');
    });
}

// Auto-refresh payment status every 30 seconds (for webhook simulation)
setInterval(function() {
    fetch('api/check_gcash_payment.php?order_id=<?= $payment['order_id'] ?>')
        .then(res => res.json())
        .then(data => {
            if (data.status === 'paid') {
                location.reload();
            }
        });
}, 30000);
</script>

</body>
</html>