<?php
session_start();
require_once 'db.php';

$order_number = isset($_GET['order']) ? $_GET['order'] : '';

if (!$order_number) {
    header("Location: index.php");
    exit();
}

// Get order details
$stmt = $conn->prepare("SELECT * FROM orders WHERE order_number = ? AND customer_id = ?");
$stmt->bind_param("si", $order_number, $_SESSION['user_id']);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if (!$order) {
    header("Location: index.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Successful - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container my-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card text-center shadow-sm">
                <div class="card-body p-5">
                    <i class="bi bi-check-circle-fill text-success display-1"></i>
                    <h2 class="mt-3">Payment Successful!</h2>
                    <p class="lead">Thank you for your purchase.</p>
                    
                    <div class="alert alert-info">
                        <strong>Order #<?= htmlspecialchars($order['order_number']) ?></strong><br>
                        Amount Paid: <strong>₱<?= number_format($order['total'], 2) ?></strong><br>
                        Payment Method: <strong>GCash</strong>
                    </div>
                    
                    <p>You will receive a confirmation email shortly.</p>
                    
                    <hr>
                    
                    <a href="my_orders.php" class="btn btn-primary">
                        <i class="bi bi-box"></i> View My Orders
                    </a>
                    <a href="shop.php" class="btn btn-outline-secondary">
                        <i class="bi bi-cart"></i> Continue Shopping
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>