<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'customer') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle cart actions
$message = '';
$message_type = '';

// Remove item
if (isset($_GET['remove'])) {
    $product_id = intval($_GET['remove']);
    $stmt = $conn->prepare("DELETE FROM cart_items WHERE customer_id = ? AND product_id = ?");
    $stmt->bind_param("ii", $user_id, $product_id);
    $stmt->execute();
    $stmt->close();
    header("Location: cart.php");
    exit();
}

// Update quantity
if (isset($_POST['update_cart'])) {
    foreach ($_POST['quantity'] as $product_id => $quantity) {
        $product_id = intval($product_id);
        $quantity = max(1, intval($quantity));
        $stmt = $conn->prepare("UPDATE cart_items SET quantity = ? WHERE customer_id = ? AND product_id = ?");
        $stmt->bind_param("iii", $quantity, $user_id, $product_id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: cart.php");
    exit();
}

// Clear cart
if (isset($_GET['clear'])) {
    $stmt = $conn->prepare("DELETE FROM cart_items WHERE customer_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();
    header("Location: cart.php");
    exit();
}

// Get cart items with price from products table
$cart = $conn->prepare("
    SELECT ci.product_id, ci.quantity, 
           p.name, p.image, p.price, p.stock_quantity
    FROM cart_items ci
    JOIN products p ON ci.product_id = p.product_id
    WHERE ci.customer_id = ?
");
$cart->bind_param("i", $user_id);
$cart->execute();
$cart_items = $cart->get_result();

$total = 0;
$items = [];
while ($item = $cart_items->fetch_assoc()) {
    // Use price from products table
    $item_price = $item['price'];
    $subtotal = $item_price * $item['quantity'];
    $total += $subtotal;
    $item['item_price'] = $item_price;
    $item['subtotal'] = $subtotal;
    $items[] = $item;
}

// Calculate totals (NO TAX)
$shipping_fee = 50;
$grand_total = $total + $shipping_fee; // No tax included
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .cart-img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
        }
        .quantity-input {
            width: 80px;
            text-align: center;
        }
        .table-cart th, .table-cart td {
            vertical-align: middle;
        }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <i class="bi bi-shield-shaded fs-3 me-2"></i>
            <span class="fw-bold">HelmetShop</span>
        </a>
        <a href="shop.php" class="btn btn-outline-light">
            <i class="bi bi-arrow-left"></i> Continue Shopping
        </a>
    </div>
</nav>

<div class="container my-5">
    <h2 class="mb-4">
        <i class="bi bi-cart3"></i> Shopping Cart
    </h2>
    
    <?php if (count($items) > 0): ?>
        <div class="row">
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="card-body p-0">
                        <form method="POST">
                            <div class="table-responsive">
                                <table class="table table-cart table-hover mb-0">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Product</th>
                                            <th>Price</th>
                                            <th>Quantity</th>
                                            <th>Subtotal</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($items as $item): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <img src="<?= htmlspecialchars($item['image']) ?>" 
                                                         class="cart-img me-3" 
                                                         alt="<?= htmlspecialchars($item['name']) ?>">
                                                    <div>
                                                        <strong><?= htmlspecialchars($item['name']) ?></strong>
                                                        <?php if ($item['stock_quantity'] <= 5): ?>
                                                            <br><small class="text-warning">Low stock!</small>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-nowrap">
                                                ₱<?= number_format($item['item_price'], 2) ?>
                                            </td>
                                            <td>
                                                <input type="number" 
                                                       name="quantity[<?= $item['product_id'] ?>]" 
                                                       value="<?= $item['quantity'] ?>" 
                                                       min="1" 
                                                       max="<?= $item['stock_quantity'] ?>"
                                                       class="form-control quantity-input">
                                            </td>
                                            <td class="text-nowrap fw-bold text-primary">
                                                ₱<?= number_format($item['subtotal'], 2) ?>
                                            </td>
                                            <td>
                                                <a href="cart.php?remove=<?= $item['product_id'] ?>" 
                                                   class="btn btn-danger btn-sm"
                                                   onclick="return confirm('Remove this item from cart?')">
                                                    <i class="bi bi-trash"></i> Remove
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot class="table-light">
                                        <tr>
                                            <td colspan="3" class="text-end fw-bold">Subtotal:</td>
                                            <td colspan="2" class="fw-bold fs-5 text-primary">
                                                ₱<?= number_format($total, 2) ?>
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            
                            <div class="p-3 border-top">
                                <div class="d-flex gap-2">
                                    <button type="submit" name="update_cart" class="btn btn-primary">
                                        <i class="bi bi-arrow-repeat"></i> Update Cart
                                    </button>
                                    <a href="cart.php?clear=1" class="btn btn-outline-danger" 
                                       onclick="return confirm('Clear entire cart? This cannot be undone.')">
                                        <i class="bi bi-trash"></i> Clear Cart
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4 mt-4 mt-lg-0">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="bi bi-receipt"></i> Order Summary</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Subtotal:</span>
                            <span class="fw-bold">₱<?= number_format($total, 2) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Shipping Fee:</span>
                            <span>₱<?= number_format($shipping_fee, 2) ?></span>
                        </div>
                        <!-- TAX REMOVED - No tax line here -->
                        <hr>
                        <div class="d-flex justify-content-between mb-3">
                            <span class="fs-5 fw-bold">Total:</span>
                            <span class="fs-5 fw-bold text-primary">
                                ₱<?= number_format($grand_total, 2) ?>
                            </span>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <a href="checkout.php" class="btn btn-primary btn-lg">
                                <i class="bi bi-truck"></i> Proceed to Checkout
                            </a>
                            
                        </div>
                    </div>
                </div>
                
                <!-- Secure payment info -->
                <div class="card shadow-sm mt-3">
                    <div class="card-body text-center text-muted">
                        <i class="bi bi-shield-check"></i> Secure Payment
                        <br>
                        <small>Your payment information is encrypted and secure. Tax-Free Shopping!</small>
                    </div>
                </div>
            </div>
        </div>
        
    <?php else: ?>
        <div class="card shadow-sm">
            <div class="card-body text-center py-5">
                <i class="bi bi-cart-x display-1 text-muted"></i>
                <h3 class="mt-3">Your cart is empty</h3>
                <p class="text-muted">Looks like you haven't added any helmets to your cart yet.</p>
                <a href="shop.php" class="btn btn-primary btn-lg">
                    <i class="bi bi-shop"></i> Browse Helmets
                </a>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Footer -->
<footer class="bg-dark text-white-50 mt-5 py-3">
    <div class="container text-center">
        <small>&copy; 2025 HelmetShop - Safe Riding Starts Here | Tax-Free Shopping!</small>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>