<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['order_success'])) {
    header("Location: index.php");
    exit();
}

$order_number = $_SESSION['order_success'];
unset($_SESSION['order_success']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Order Success - HelmetShop</title>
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
                    <h2 class="mt-3">Order Placed Successfully!</h2>
                    <p class="lead">Thank you for your purchase.</p>
                    <p>Your order number is: <strong><?= $order_number ?></strong></p>
                    <p class="text-muted">We'll send you updates about your order status.</p>
                    <hr>
                    <a href="my_orders.php" class="btn btn-primary">View My Orders</a>
                    <a href="shop.php" class="btn btn-outline-secondary">Continue Shopping</a>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>