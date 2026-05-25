<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'customer') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get cart items - now using price from cart_items
$cart = $conn->prepare("
    SELECT ci.product_id, ci.quantity, ci.price, 
           p.name, p.stock_quantity
    FROM cart_items ci
    JOIN products p ON ci.product_id = p.product_id
    WHERE ci.customer_id = ?
");
$cart->bind_param("i", $user_id);
$cart->execute();
$cart_items = $cart->get_result();

if ($cart_items->num_rows == 0) {
    header("Location: cart.php");
    exit();
}

// Calculate totals using price from cart_items (NO TAX)
$subtotal = 0;
$cart_items_array = [];
while ($item = $cart_items->fetch_assoc()) {
    $item_price = $item['price']; // Price from cart_items
    $item_subtotal = $item_price * $item['quantity'];
    $subtotal += $item_subtotal;
    $item['item_price'] = $item_price;
    $item['subtotal'] = $item_subtotal;
    $cart_items_array[] = $item;
}
$cart_items->data_seek(0); // Reset pointer for later use

$shipping_fee = 50;
$tax = 0; // TAX REMOVED
$total = $subtotal + $shipping_fee; // No tax included

// Get user info
$user = $conn->prepare("SELECT fullname, email, phone FROM users WHERE user_id = ?");
$user->bind_param("i", $user_id);
$user->execute();
$user_data = $user->get_result()->fetch_assoc();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $city = trim($_POST['city']);
    $province = trim($_POST['province']);
    $postal_code = trim($_POST['postal_code'] ?? '');
    $payment_method = $_POST['payment_method'];
    $notes = trim($_POST['notes'] ?? '');
    
    // Validate
    if (empty($fullname) || empty($email) || empty($phone) || empty($address) || empty($city) || empty($province)) {
        $error = "Please fill in all required fields";
    } elseif (!in_array($payment_method, ['cod', 'gcash', 'credit_card'])) {
        $error = "Please select a valid payment method";
    } else {
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Create order (with tax = 0)
            $order_number = generate_order_number();
            $stmt = $conn->prepare("
                INSERT INTO orders (customer_id, order_number, fullname, email, phone, address, city, province, 
                                   postal_code, subtotal, shipping_fee, tax, total, payment_method, notes, order_status, payment_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending')
            ");
            $stmt->bind_param("issssssssddddss", 
                $user_id, $order_number, $fullname, $email, $phone, $address, $city, $province, $postal_code,
                $subtotal, $shipping_fee, $tax, $total, $payment_method, $notes
            );
            $stmt->execute();
            $order_id = $conn->insert_id;
            
            // Add order items and update stock
            $stmt_item = $conn->prepare("
                INSERT INTO order_items (order_id, product_id, product_name, quantity, price, subtotal)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt_stock = $conn->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE product_id = ?");
            
            // Reset pointer and iterate through cart items
            $cart_items->data_seek(0);
            while ($item = $cart_items->fetch_assoc()) {
                $item_price = $item['price'];
                $item_subtotal = $item_price * $item['quantity'];
                
                $stmt_item->bind_param("iisidd", $order_id, $item['product_id'], $item['name'], $item['quantity'], $item_price, $item_subtotal);
                $stmt_item->execute();
                
                $stmt_stock->bind_param("ii", $item['quantity'], $item['product_id']);
                $stmt_stock->execute();
            }
            
            // Clear cart
            $stmt_clear = $conn->prepare("DELETE FROM cart_items WHERE customer_id = ?");
            $stmt_clear->bind_param("i", $user_id);
            $stmt_clear->execute();
            
            $conn->commit();
            
            // Add notification
            add_notification($user_id, 'Order Placed', "Your order #{$order_number} has been placed successfully");
            
            $_SESSION['order_success'] = $order_number;
            
            // Redirect based on payment method
            if ($payment_method == 'gcash') {
                header("Location: checkout_gcash.php?order_id=" . $order_id);
            } else {
                header("Location: checkout_success.php");
            }
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to place order: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .order-summary-item {
            border-bottom: 1px solid #e9ecef;
            padding: 10px 0;
        }
        .order-summary-item:last-child {
            border-bottom: none;
        }
        .payment-method-card {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 10px;
        }
        .payment-method-card:hover {
            border-color: #007bff;
            background: #f8f9fa;
        }
        .payment-method-card.active {
            border-color: #007bff;
            background: #e7f1ff;
        }
        .payment-method-card input {
            margin-right: 10px;
        }
    </style>
</head>
<body class="bg-light">

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <i class="bi bi-shield-shaded fs-3 me-2"></i>
            <span class="fw-bold">HelmetShop</span>
        </a>
        <a href="cart.php" class="btn btn-outline-light">
            <i class="bi bi-arrow-left"></i> Back to Cart
        </a>
    </div>
</nav>

<div class="container my-5">
    <div class="row">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="bi bi-info-circle"></i> Checkout Information</h4>
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <?= htmlspecialchars($error) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" id="checkoutForm">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Full Name *</label>
                                <input type="text" name="fullname" class="form-control" 
                                       value="<?= htmlspecialchars($user_data['fullname'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Email *</label>
                                <input type="email" name="email" class="form-control" 
                                       value="<?= htmlspecialchars($user_data['email'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Phone *</label>
                                <input type="text" name="phone" class="form-control" 
                                       value="<?= htmlspecialchars($user_data['phone'] ?? '') ?>" required>
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label fw-bold">Address *</label>
                                <textarea name="address" class="form-control" rows="2" required></textarea>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-bold">City *</label>
                                <input type="text" name="city" class="form-control" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-bold">Province *</label>
                                <input type="text" name="province" class="form-control" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-bold">Postal Code</label>
                                <input type="text" name="postal_code" class="form-control">
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label fw-bold">Payment Method *</label>
                                
                                <div class="payment-method-card" onclick="selectPayment('cod')">
                                    <input type="radio" name="payment_method" value="cod" id="cod" required>
                                    <label for="cod" class="fw-bold">
                                        <i class="bi bi-cash-stack text-success"></i> Cash on Delivery (COD)
                                    </label>
                                    <br><small class="text-muted ms-4">Pay when you receive your order</small>
                                </div>
                                
                                <div class="payment-method-card" onclick="selectPayment('gcash')">
                                    <input type="radio" name="payment_method" value="gcash" id="gcash">
                                    <label for="gcash" class="fw-bold">
                                        <img src="gcash.jpg" alt="GCash" style="height: 18px;">
                                        GCash
                                    </label>
                                    <br><small class="text-muted ms-4">Pay via GCash mobile app</small>
                                </div>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">Order Notes (Optional)</label>
                                <textarea name="notes" class="form-control" rows="2" 
                                          placeholder="Special instructions for delivery..."></textarea>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary btn-lg w-100">
                            <i class="bi bi-check-circle"></i> Place Order
                        </button>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-lg-5 mt-4 mt-lg-0">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="bi bi-receipt"></i> Order Summary</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <?php foreach($cart_items_array as $item): ?>
                        <div class="order-summary-item d-flex justify-content-between">
                            <span>
                                <?= htmlspecialchars($item['name']) ?> 
                                <span class="text-muted">x<?= $item['quantity'] ?></span>
                            </span>
                            <span class="fw-bold">₱<?= number_format($item['subtotal'], 2) ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <hr>
                    
                    <div class="d-flex justify-content-between mb-2">
                        <span>Subtotal:</span>
                        <span>₱<?= number_format($subtotal, 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Shipping Fee:</span>
                        <span>₱<?= number_format($shipping_fee, 2) ?></span>
                    </div>
                    
                    <hr class="my-3">
                    
                    <div class="d-flex justify-content-between mb-3">
                        <span class="fs-5 fw-bold">Total:</span>
                        <span class="fs-5 fw-bold text-primary">₱<?= number_format($total, 2) ?></span>
                    </div>
                    
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle"></i>
                        <small>Free shipping on orders over ₱3,000! (Tax-Free)</small>
                    </div>
                </div>
            </div>
            
            <!-- Secure Payment Badge -->
            <div class="card shadow-sm mt-3">
                <div class="card-body text-center text-muted">
                    <i class="bi bi-shield-lock-fill fs-4"></i>
                    <p class="mb-0 small">Your payment is secure and encrypted</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function selectPayment(method) {
    // Remove active class from all payment cards
    document.querySelectorAll('.payment-method-card').forEach(card => {
        card.classList.remove('active');
    });
    
    // Add active class to selected card
    event.currentTarget.classList.add('active');
    
    // Check the radio button
    document.getElementById(method).checked = true;
}

// Auto-select COD if no payment selected
document.addEventListener('DOMContentLoaded', function() {
    const codRadio = document.getElementById('cod');
    if (codRadio && !document.querySelector('input[name="payment_method"]:checked')) {
        codRadio.checked = true;
        document.querySelector('.payment-method-card').classList.add('active');
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>