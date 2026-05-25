<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'customer') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// Handle cancel request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_cancel'])) {
    $order_id = intval($_POST['order_id']);
    $cancel_reason = trim($_POST['cancel_reason'] ?? '');
    
    // Check if order exists and belongs to user
    $check_order = $conn->prepare("SELECT order_id, order_status FROM orders WHERE order_id = ? AND customer_id = ?");
    $check_order->bind_param("ii", $order_id, $user_id);
    $check_order->execute();
    $order = $check_order->get_result()->fetch_assoc();
    
    if (!$order) {
        $message = "Order not found.";
        $message_type = "danger";
    } elseif (!in_array($order['order_status'], ['pending', 'processing'])) {
        $message = "This order cannot be cancelled because it is already " . $order['order_status'];
        $message_type = "danger";
    } else {
        // Check if cancel request already exists
        $check_request = $conn->prepare("SELECT cancel_id FROM cancel_requests WHERE order_id = ? AND customer_id = ?");
        $check_request->bind_param("ii", $order_id, $user_id);
        $check_request->execute();
        
        if ($check_request->get_result()->num_rows > 0) {
            $message = "You have already submitted a cancel request for this order.";
            $message_type = "warning";
        } else {
            // Insert cancel request
            $insert = $conn->prepare("INSERT INTO cancel_requests (order_id, customer_id, reason, status) VALUES (?, ?, ?, 'pending')");
            $insert->bind_param("iis", $order_id, $user_id, $cancel_reason);
            
            if ($insert->execute()) {
                // Add notification for admin (you can implement this)
                $message = "Cancel request submitted successfully! Admin will review your request.";
                $message_type = "success";
            } else {
                $message = "Failed to submit cancel request. Please try again.";
                $message_type = "danger";
            }
            $insert->close();
        }
        $check_request->close();
    }
    $check_order->close();
}

// Get user orders
$orders = $conn->prepare("
    SELECT o.*, 
           (SELECT status FROM cancel_requests WHERE order_id = o.order_id AND customer_id = o.customer_id LIMIT 1) as cancel_status
    FROM orders o 
    WHERE o.customer_id = ? 
    ORDER BY o.created_at DESC
");
$orders->bind_param("i", $user_id);
$orders->execute();
$user_orders = $orders->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Orders - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .order-card {
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .order-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        .modal-product-img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
        }
        .cancel-request-badge {
            font-size: 11px;
            padding: 3px 8px;
        }
        .alert-fixed {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            animation: slideIn 0.5s ease-out;
        }
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
    </style>
</head>
<body class="bg-light">

<!-- Alert Message -->
<?php if ($message): ?>
<div class="alert alert-<?= $message_type ?> alert-dismissible fade show alert-fixed" role="alert">
    <i class="bi bi-<?= $message_type == 'success' ? 'check-circle-fill' : ($message_type == 'warning' ? 'exclamation-triangle-fill' : 'x-circle-fill') ?> me-2"></i>
    <?= htmlspecialchars($message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <i class="bi bi-shield-shaded fs-3 me-2"></i>
            <span class="fw-bold">HelmetShop</span>
        </a>
        <a href="index.php" class="btn btn-outline-light">
            <i class="bi bi-arrow-left"></i> Back to Store
        </a>
    </div>
</nav>

<div class="container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>
            <i class="bi bi-box-seam"></i> My Orders
        </h2>
        <a href="profile.php" class="btn btn-outline-primary">
            <i class="bi bi-person"></i> My Profile
        </a>
    </div>
    
    <?php if ($user_orders->num_rows > 0): ?>
        <div class="row">
            <?php while ($order = $user_orders->fetch_assoc()): 
                $can_cancel = in_array($order['order_status'], ['pending', 'processing']);
                $has_cancel_request = $order['cancel_status'] == 'pending';
                $cancel_approved = $order['cancel_status'] == 'approved';
                $cancel_rejected = $order['cancel_status'] == 'rejected';
            ?>
            <div class="col-md-6 col-lg-4 mb-4">
                <div class="card order-card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong class="text-primary">
                                <i class="bi bi-upc-scan"></i> <?= htmlspecialchars($order['order_number']) ?>
                            </strong>
                            <span class="status-badge bg-<?= 
                                $order['order_status'] == 'delivered' ? 'success' :
                                ($order['order_status'] == 'cancelled' ? 'danger' :
                                ($order['order_status'] == 'shipped' ? 'info' : 'warning'))
                            ?> text-white">
                                <?= ucfirst($order['order_status']) ?>
                            </span>
                        </div>
                        <?php if ($has_cancel_request): ?>
                        <div class="mt-2">
                            <span class="badge bg-warning text-dark cancel-request-badge">
                                <i class="bi bi-clock-history"></i> Cancel Request Pending
                            </span>
                        </div>
                        <?php elseif ($cancel_approved): ?>
                        <div class="mt-2">
                            <span class="badge bg-success cancel-request-badge">
                                <i class="bi bi-check-circle"></i> Cancel Approved
                            </span>
                        </div>
                        <?php elseif ($cancel_rejected): ?>
                        <div class="mt-2">
                            <span class="badge bg-danger cancel-request-badge">
                                <i class="bi bi-x-circle"></i> Cancel Rejected
                            </span>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">
                                    <i class="bi bi-calendar"></i> Order Date:
                                </span>
                                <span><?= date('M d, Y', strtotime($order['created_at'])) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">
                                    <i class="bi bi-cash-stack"></i> Total Amount:
                                </span>
                                <span class="fw-bold text-primary">₱<?= number_format($order['total'], 2) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">
                                    <i class="bi bi-credit-card"></i> Payment:
                                </span>
                                <span>
                                    <?php if ($order['payment_method'] == 'gcash'): ?>
                                        <span class="badge bg-info">GCash</span>
                                    <?php elseif ($order['payment_method'] == 'cod'): ?>
                                        <span class="badge bg-secondary">Cash on Delivery</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?= strtoupper($order['payment_method']) ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if ($order['tracking_number']): ?>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">
                                    <i class="bi bi-truck"></i> Tracking #:
                                </span>
                                <span><code><?= htmlspecialchars($order['tracking_number']) ?></code></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <a href="track.php?order=<?= urlencode($order['order_number']) ?>" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-geo-alt"></i> Track Order
                            </a>
                            <button type="button" class="btn btn-primary btn-sm view-details-btn" 
                                    data-order-id="<?= $order['order_id'] ?>">
                                <i class="bi bi-eye"></i> View Details
                            </button>
                            
                            <?php if ($can_cancel && !$has_cancel_request && !$cancel_approved): ?>
                            <button type="button" class="btn btn-danger btn-sm" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#cancelModal"
                                    data-order-id="<?= $order['order_id'] ?>"
                                    data-order-number="<?= htmlspecialchars($order['order_number']) ?>">
                                <i class="bi bi-x-circle"></i> Request Cancellation
                            </button>
                            <?php elseif ($has_cancel_request): ?>
                            <button class="btn btn-secondary btn-sm" disabled>
                                <i class="bi bi-clock-history"></i> Cancellation Pending
                            </button>
                            <?php elseif ($cancel_approved): ?>
                            <button class="btn btn-success btn-sm" disabled>
                                <i class="bi bi-check-circle"></i> Order Cancelled
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    <?php else: ?>
        <div class="card shadow-sm">
            <div class="card-body text-center py-5">
                <i class="bi bi-inbox display-1 text-muted"></i>
                <h3 class="mt-3">No Orders Yet</h3>
                <p class="text-muted">You haven't placed any orders yet. Start shopping now!</p>
                <a href="shop.php" class="btn btn-primary btn-lg">
                    <i class="bi bi-shop"></i> Start Shopping
                </a>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Cancel Request Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle"></i> Request Order Cancellation
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="order_id" id="cancel_order_id">
                    <div class="alert alert-warning">
                        <i class="bi bi-info-circle"></i>
                        <strong>Important:</strong> Cancellation requests are subject to admin approval.
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Order Number</label>
                        <input type="text" class="form-control" id="cancel_order_number" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Reason for Cancellation</label>
                        <textarea name="cancel_reason" class="form-control" rows="4" 
                                  placeholder="Please tell us why you want to cancel this order..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="request_cancel" class="btn btn-danger">
                        <i class="bi bi-send"></i> Submit Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Order Details Modal -->
<div class="modal fade" id="orderModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-receipt"></i> Order Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="orderDetailsLoader" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading order details...</p>
                </div>
                <div id="orderDetailsContent" style="display: none;">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Order Number:</strong></p>
                            <p class="text-muted" id="modalOrderNumber"></p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Order Date:</strong></p>
                            <p class="text-muted" id="modalOrderDate"></p>
                        </div>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Order Status:</strong></p>
                            <span id="modalOrderStatus" class="badge"></span>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Payment Method:</strong></p>
                            <p class="text-muted" id="modalPaymentMethod"></p>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <h6 class="mb-3"><i class="bi bi-box-seam"></i> Order Items</h6>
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
                            <tbody id="orderItemsTable">
                                <tr>
                                    <td colspan="4" class="text-center">Loading items...</td>
                                </tr>
                            </tbody>
                            <tfoot class="table-secondary">
                                <tr>
                                    <td colspan="3" class="text-end fw-bold">Subtotal:</td>
                                    <td class="fw-bold text-primary" id="modalSubtotal">₱0.00</td>
                                </tr>
                                <tr>
                                    <td colspan="3" class="text-end fw-bold">Shipping Fee:</td>
                                    <td class="fw-bold" id="modalShippingFee">₱50.00</td>
                                </tr>
                                <tr class="table-primary">
                                    <td colspan="3" class="text-end fw-bold fs-5">TOTAL:</td>
                                    <td class="fw-bold fs-5 text-primary" id="modalTotal">₱0.00</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="#" id="trackOrderBtn" class="btn btn-primary">
                    <i class="bi bi-geo-alt"></i> Track Order
                </a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Cancel Modal - populate order info
    const cancelModal = document.getElementById('cancelModal');
    cancelModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        const orderId = button.getAttribute('data-order-id');
        const orderNumber = button.getAttribute('data-order-number');
        
        document.getElementById('cancel_order_id').value = orderId;
        document.getElementById('cancel_order_number').value = orderNumber;
    });
    
    // Order Details Modal
    const orderModal = document.getElementById('orderModal');
    
    document.querySelectorAll('.view-details-btn').forEach(button => {
        button.addEventListener('click', function() {
            const orderId = this.getAttribute('data-order-id');
            
            document.getElementById('orderDetailsLoader').style.display = 'block';
            document.getElementById('orderDetailsContent').style.display = 'none';
            
            fetch(`get_order_items.php?order_id=${orderId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('modalOrderNumber').innerHTML = data.order_info.order_number;
                        document.getElementById('modalOrderDate').innerHTML = new Date(data.order_info.created_at).toLocaleDateString('en-US', {
                            year: 'numeric', month: 'long', day: 'numeric'
                        });
                        document.getElementById('modalPaymentMethod').innerHTML = data.order_info.payment_method.toUpperCase();
                        
                        let statusBg = 'warning';
                        if (data.order_info.order_status === 'delivered') statusBg = 'success';
                        else if (data.order_info.order_status === 'cancelled') statusBg = 'danger';
                        else if (data.order_info.order_status === 'shipped') statusBg = 'info';
                        
                        const statusBadge = document.getElementById('modalOrderStatus');
                        statusBadge.innerHTML = data.order_info.order_status.charAt(0).toUpperCase() + data.order_info.order_status.slice(1);
                        statusBadge.className = `badge bg-${statusBg} p-2`;
                        
                        document.getElementById('modalSubtotal').innerHTML = `₱${parseFloat(data.order_info.subtotal).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
                        document.getElementById('modalShippingFee').innerHTML = `₱${parseFloat(data.order_info.shipping_fee).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
                        document.getElementById('modalTotal').innerHTML = `₱${parseFloat(data.order_info.total).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
                        
                        document.getElementById('trackOrderBtn').href = `track.php?order=${encodeURIComponent(data.order_info.order_number)}`;
                        
                        const tbody = document.getElementById('orderItemsTable');
                        tbody.innerHTML = '';
                        
                        if (data.items.length > 0) {
                            data.items.forEach(item => {
                                const price = parseFloat(item.price).toLocaleString('en-US', {minimumFractionDigits: 2});
                                const subtotal = parseFloat(item.subtotal).toLocaleString('en-US', {minimumFractionDigits: 2});
                                
                                const row = `
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                ${item.image ? `<img src="${item.image}" class="modal-product-img me-2">` : '<i class="bi bi-image text-muted me-2 fs-1"></i>'}
                                                ${item.product_name}
                                            </div>
                                        </td>
                                        <td class="text-nowrap">₱${price}</td>
                                        <td>${item.quantity}</td>
                                        <td class="text-nowrap fw-bold text-primary">₱${subtotal}</td>
                                    </tr>
                                `;
                                tbody.insertAdjacentHTML('beforeend', row);
                            });
                        } else {
                            tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted">No items found</td></tr>';
                        }
                        
                        document.getElementById('orderDetailsLoader').style.display = 'none';
                        document.getElementById('orderDetailsContent').style.display = 'block';
                    } else {
                        document.getElementById('orderItemsTable').innerHTML = '<tr><td colspan="4" class="text-center text-danger">Failed to load items</td></tr>';
                        document.getElementById('orderDetailsLoader').style.display = 'none';
                        document.getElementById('orderDetailsContent').style.display = 'block';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('orderItemsTable').innerHTML = '<tr><td colspan="4" class="text-center text-danger">Error loading items</td></tr>';
                    document.getElementById('orderDetailsLoader').style.display = 'none';
                    document.getElementById('orderDetailsContent').style.display = 'block';
                });
            
            const modal = new bootstrap.Modal(orderModal);
            modal.show();
        });
    });
    
    // Auto-dismiss alerts after 5 seconds
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert-fixed');
        alerts.forEach(function(alert) {
            alert.style.display = 'none';
        });
    }, 5000);
});
</script>

</body>
</html>