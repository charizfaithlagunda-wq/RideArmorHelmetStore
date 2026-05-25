<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$order_id = intval($_GET['id'] ?? 0);

// Get order details
$order = $conn->prepare("
    SELECT o.*, u.fullname as customer_name, u.email as customer_email, u.phone as customer_phone
    FROM orders o
    JOIN users u ON o.customer_id = u.user_id
    WHERE o.order_id = ?
");
$order->bind_param("i", $order_id);
$order->execute();
$order_data = $order->get_result()->fetch_assoc();

if (!$order_data) {
    die("Order not found");
}

// Get order items
$items = $conn->prepare("
    SELECT oi.*, p.image
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.product_id
    WHERE oi.order_id = ?
");
$items->bind_param("i", $order_id);
$items->execute();
$order_items = $items->get_result();

// Calculate totals from order_items
$calculated_subtotal = 0;
$order_items_list = [];
while ($item = $order_items->fetch_assoc()) {
    $item_price = $item['price'] ?? 0;
    $item_quantity = $item['quantity'] ?? 1;
    $item_subtotal = $item_price * $item_quantity;
    $calculated_subtotal += $item_subtotal;
    $item['item_subtotal'] = $item_subtotal;
    $order_items_list[] = $item;
}

// Get shipping fee (default 50 if not set)
$shipping_fee = $order_data['shipping_fee'] ?? 50;

// Calculate final total = subtotal + shipping fee
$display_subtotal = ($order_data['subtotal'] > 0) ? $order_data['subtotal'] : $calculated_subtotal;
$display_total = $display_subtotal + $shipping_fee;  // Explicit addition of shipping fee

// Update order status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $status = $_POST['status'];
    $tracking_number = $_POST['tracking_number'] ?? null;
    
    $update = $conn->prepare("
        UPDATE orders SET order_status = ?, tracking_number = ?, updated_at = NOW()
        WHERE order_id = ?
    ");
    $update->bind_param("ssi", $status, $tracking_number, $order_id);
    
    if ($update->execute()) {
        add_notification($order_data['customer_id'], 'Order Update', 
            "Your order #{$order_data['order_number']} status has been updated to " . ucfirst($status));
        $_SESSION['success'] = "Order status updated";
        header("Location: admin_order_view.php?id=" . $order_id);
        exit();
    }
}

// Update payment status (for GCash)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_payment'])) {
    $payment_status = $_POST['payment_status'];
    
    $update = $conn->prepare("
        UPDATE orders SET payment_status = ?, updated_at = NOW()
        WHERE order_id = ?
    ");
    $update->bind_param("si", $payment_status, $order_id);
    
    if ($update->execute()) {
        if ($payment_status == 'paid') {
            add_notification($order_data['customer_id'], 'Payment Confirmed', 
                "Your payment for order #{$order_data['order_number']} has been confirmed.");
        }
        $_SESSION['success'] = "Payment status updated";
        header("Location: admin_order_view.php?id=" . $order_id);
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Order #<?= htmlspecialchars($order_data['order_number']) ?> - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Order #<?= htmlspecialchars($order_data['order_number']) ?></h2>
        <a href="admin_dashboard.php#orders" class="btn btn-secondary">← Back to Dashboard</a>
    </div>
    
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <div class="row">
        <div class="col-md-8">
            <!-- Order Items -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="bi bi-box-seam"></i> Order Items</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Product</th>
                                    <th>Price</th>
                                    <th>Quantity</th>
                                    <th>Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($order_items_list) > 0): ?>
                                    <?php foreach($order_items_list as $item): ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($item['image'])): ?>
                                                <img src="<?= htmlspecialchars($item['image']) ?>" width="50" class="me-2 rounded">
                                            <?php else: ?>
                                                <i class="bi bi-image text-muted"></i>
                                            <?php endif; ?>
                                            <?= htmlspecialchars($item['product_name'] ?? 'Unknown Product') ?>
                                        </td>
                                        <td class="text-nowrap">
                                            ₱<?= number_format($item['price'] ?? 0, 2) ?>
                                        </td>
                                        <td>
                                            <?= $item['quantity'] ?? 1 ?>
                                        </td>
                                        <td class="text-nowrap fw-bold text-primary">
                                            ₱<?= number_format($item['item_subtotal'], 2) ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-4">
                                            <i class="bi bi-inbox fs-1"></i>
                                            <p class="mt-2">No items found for this order</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <tfoot class="table-secondary">
                                <tr>
                                    <td colspan="3" class="text-end fw-bold">Subtotal:</td>
                                    <td class="fw-bold">₱<?= number_format($display_subtotal, 2) ?></td>
                                </tr>
                                <tr>
                                    <td colspan="3" class="text-end fw-bold">
                                        <i class="bi bi-truck"></i> Shipping Fee:
                                    </td>
                                    <td class="fw-bold">₱<?= number_format($shipping_fee, 2) ?></td>
                                </tr>
                                <tr class="table-primary">
                                    <td colspan="3" class="text-end fw-bold fs-5">
                                        <i class="bi bi-calculator"></i> TOTAL (Subtotal + Shipping):
                                    </td>
                                    <td class="fw-bold fs-5 text-primary">
                                        ₱<?= number_format($display_total, 2) ?>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <!-- Order Information -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="bi bi-info-circle"></i> Order Information</h5>
                </div>
                <div class="card-body">
                    <p><strong>Order Date:</strong><br><?= date('F d, Y h:i A', strtotime($order_data['created_at'] ?? 'now')) ?></p>
                    <p><strong>Order Number:</strong><br><code><?= htmlspecialchars($order_data['order_number']) ?></code></p>
                    <p><strong>Payment Method:</strong><br>
                        <?php 
                        $payment_method = $order_data['payment_method'] ?? 'cod';
                        if ($payment_method == 'gcash'): ?>
                            <span class="badge bg-info">
                                <i class="bi bi-phone"></i> GCash
                            </span>
                        <?php elseif ($payment_method == 'cod'): ?>
                            <span class="badge bg-secondary">Cash on Delivery</span>
                        <?php else: ?>
                            <span class="badge bg-secondary"><?= strtoupper($payment_method) ?></span>
                        <?php endif; ?>
                    </p>
                    <p><strong>Payment Status:</strong><br>
                        <span class="badge bg-<?= ($order_data['payment_status'] ?? 'pending') == 'paid' ? 'success' : (($order_data['payment_status'] ?? 'pending') == 'pending' ? 'warning' : 'danger') ?>">
                            <?= ucfirst($order_data['payment_status'] ?? 'pending') ?>
                        </span>
                    </p>
                    
                    <?php if (isset($order_data['gcash_reference_number']) && !empty($order_data['gcash_reference_number'])): ?>
                    <p><strong>GCash Reference #:</strong><br>
                        <code><?= htmlspecialchars($order_data['gcash_reference_number']) ?></code>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (isset($order_data['payment_verified_at']) && !empty($order_data['payment_verified_at'])): ?>
                    <p><strong>Payment Verified:</strong><br><?= date('F d, Y h:i A', strtotime($order_data['payment_verified_at'])) ?></p>
                    <?php endif; ?>
                    
                    <?php if (!empty($order_data['tracking_number'])): ?>
                    <p><strong>Tracking Number:</strong><br>
                        <code><?= htmlspecialchars($order_data['tracking_number']) ?></code>
                    </p>
                    <?php endif; ?>
                    
                    <!-- Display breakdown -->
                    <hr>
                    <p class="mb-1"><strong>Breakdown:</strong></p>
                    <p class="mb-0 text-muted small">Subtotal: ₱<?= number_format($display_subtotal, 2) ?></p>
                    <p class="mb-0 text-muted small">Shipping Fee: ₱<?= number_format($shipping_fee, 2) ?></p>
                    <p class="mt-1 fw-bold">Final Total: ₱<?= number_format($display_total, 2) ?></p>
                </div>
            </div>
            
            <!-- Customer Information -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="bi bi-person"></i> Customer Information</h5>
                </div>
                <div class="card-body">
                    <p><strong>Name:</strong><br><?= htmlspecialchars($order_data['customer_name'] ?? 'N/A') ?></p>
                    <p><strong>Email:</strong><br><?= htmlspecialchars($order_data['customer_email'] ?? 'N/A') ?></p>
                    <p><strong>Phone:</strong><br><?= htmlspecialchars($order_data['customer_phone'] ?? 'N/A') ?></p>
                </div>
            </div>
            
            <!-- Shipping Address -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-geo-alt"></i> Shipping Address</h5>
                </div>
                <div class="card-body">
                    <p><?= nl2br(htmlspecialchars($order_data['address'] ?? 'N/A')) ?></p>
                    <p class="mb-0"><strong>City:</strong> <?= htmlspecialchars($order_data['city'] ?? 'N/A') ?></p>
                    <p class="mb-0"><strong>Province:</strong> <?= htmlspecialchars($order_data['province'] ?? 'N/A') ?></p>
                    <?php if (!empty($order_data['postal_code'])): ?>
                    <p class="mb-0"><strong>Postal Code:</strong> <?= htmlspecialchars($order_data['postal_code']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Update Status Form -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-warning">
                    <h5 class="mb-0"><i class="bi bi-arrow-repeat"></i> Update Order Status</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Order Status</label>
                            <select name="status" class="form-select" required>
                                <option value="pending" <?= ($order_data['order_status'] ?? 'pending') == 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="processing" <?= ($order_data['order_status'] ?? '') == 'processing' ? 'selected' : '' ?>>Processing</option>
                                <option value="shipped" <?= ($order_data['order_status'] ?? '') == 'shipped' ? 'selected' : '' ?>>Shipped</option>
                                <option value="delivered" <?= ($order_data['order_status'] ?? '') == 'delivered' ? 'selected' : '' ?>>Delivered</option>
                                <option value="cancelled" <?= ($order_data['order_status'] ?? '') == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Tracking Number</label>
                            <input type="text" name="tracking_number" class="form-control" 
                                   value="<?= htmlspecialchars($order_data['tracking_number'] ?? '') ?>"
                                   placeholder="Enter tracking number">
                        </div>
                        <button type="submit" name="update_status" class="btn btn-primary w-100">
                            <i class="bi bi-save"></i> Update Status
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Update Payment Status (for GCash orders) -->
            <?php if (($order_data['payment_method'] ?? '') == 'gcash' && ($order_data['payment_status'] ?? 'pending') != 'paid'): ?>
            <div class="card shadow-sm">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-cash"></i> Update Payment Status</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Payment Status</label>
                            <select name="payment_status" class="form-select" required>
                                <option value="pending" <?= ($order_data['payment_status'] ?? 'pending') == 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="paid">Paid</option>
                                <option value="failed">Failed</option>
                            </select>
                        </div>
                        <button type="submit" name="update_payment" class="btn btn-success w-100">
                            <i class="bi bi-check-circle"></i> Update Payment
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>