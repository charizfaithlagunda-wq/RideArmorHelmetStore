<?php
session_start();
require_once 'db.php';

$order_number = isset($_GET['order']) ? $_GET['order'] : '';
$email = isset($_POST['email']) ? $_POST['email'] : '';
$tracking_result = null;
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['track'])) {
    $order_number = trim($_POST['order_number']);
    $email = trim($_POST['email']);
    
    if (empty($order_number) || empty($email)) {
        $error_message = "Please enter both Order Number and Email address.";
    } else {
        $stmt = $conn->prepare("
            SELECT o.*, GROUP_CONCAT(oi.product_name SEPARATOR ', ') as products
            FROM orders o
            LEFT JOIN order_items oi ON o.order_id = oi.order_id
            WHERE o.order_number = ? AND o.email = ?
            GROUP BY o.order_id
        ");
        $stmt->bind_param("ss", $order_number, $email);
        $stmt->execute();
        $tracking_result = $stmt->get_result()->fetch_assoc();
        
        if (!$tracking_result) {
            $error_message = "Order not found. Please check your Order Number and Email.";
        }
    }
}

// Function to get status color
function getStatusColor($status) {
    switch($status) {
        case 'pending':
            return 'warning';
        case 'processing':
            return 'info';
        case 'shipped':
            return 'primary';
        case 'delivered':
            return 'success';
        case 'cancelled':
            return 'danger';
        default:
            return 'secondary';
    }
}

// Function to get status icon
function getStatusIcon($status) {
    switch($status) {
        case 'pending':
            return 'bi-clock-history';
        case 'processing':
            return 'bi-gear';
        case 'shipped':
            return 'bi-truck';
        case 'delivered':
            return 'bi-check-circle-fill';
        case 'cancelled':
            return 'bi-x-circle-fill';
        default:
            return 'bi-question-circle';
    }
}

// Function to get status message
function getStatusMessage($status) {
    switch($status) {
        case 'pending':
            return 'Your order is pending confirmation.';
        case 'processing':
            return 'Your order is being processed.';
        case 'shipped':
            return 'Your order has been shipped!';
        case 'delivered':
            return 'Your order has been delivered. Thank you!';
        case 'cancelled':
            return 'Your order has been cancelled.';
        default:
            return 'Status unknown.';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Track Order - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .track-step {
            text-align: center;
            position: relative;
            flex: 1;
        }
        .track-step .step-icon {
            width: 60px;
            height: 60px;
            background: #e9ecef;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            font-size: 24px;
            transition: all 0.3s ease;
            position: relative;
            z-index: 2;
        }
        .track-step.completed .step-icon {
            background: #28a745;
            color: white;
            transform: scale(1.05);
            box-shadow: 0 0 10px rgba(40,167,69,0.5);
        }
        .track-step.active .step-icon {
            background: #ffc107;
            color: #000;
            animation: pulse 1.5s infinite;
        }
        .track-step.completed .step-label {
            color: #28a745;
            font-weight: bold;
        }
        .track-step.active .step-label {
            color: #ffc107;
            font-weight: bold;
        }
        .track-line {
            position: absolute;
            top: 30px;
            left: 50%;
            width: 100%;
            height: 3px;
            background: #e9ecef;
            z-index: 1;
        }
        .track-line.completed {
            background: #28a745;
        }
        .track-step:last-child .track-line {
            display: none;
        }
        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(255,193,7,0.7);
                transform: scale(1);
            }
            70% {
                box-shadow: 0 0 0 10px rgba(255,193,7,0);
                transform: scale(1.05);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(255,193,7,0);
                transform: scale(1);
            }
        }
        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: bold;
        }
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .order-info-card {
            transition: transform 0.3s;
        }
        .order-info-card:hover {
            transform: translateY(-3px);
        }
    </style>
</head>
<body class="bg-light">

<div class="container my-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm border-0 fade-in">
                <div class="card-header bg-primary text-white text-center py-3">
                    <i class="bi bi-box-seam fs-1"></i>
                    <h4 class="mb-0 mt-2">Track Your Order</h4>
                    <p class="mb-0 small">Enter your order details to track status</p>
                </div>
                <div class="card-body">
                    <?php if ($error_message): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <?= htmlspecialchars($error_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!$tracking_result): ?>
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                <i class="bi bi-upc-scan"></i> Order Number
                            </label>
                            <input type="text" name="order_number" class="form-control form-control-lg" 
                                   value="<?= htmlspecialchars($order_number) ?>" 
                                   placeholder="e.g., ORD-20241225-ABC123" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">
                                <i class="bi bi-envelope"></i> Email Address
                            </label>
                            <input type="email" name="email" class="form-control form-control-lg" 
                                   placeholder="Enter your email used during checkout" required>
                        </div>
                        <button type="submit" name="track" class="btn btn-primary btn-lg w-100">
                            <i class="bi bi-search"></i> Track Order
                        </button>
                    </form>
                    
                    <div class="text-center mt-4">
                        <small class="text-muted">
                            <i class="bi bi-info-circle"></i> 
                            Don't have an order number? Check your email confirmation.
                        </small>
                    </div>
                    
                    <?php else: ?>
                        <!-- Order Header with Status Badge -->
                        <div class="text-center mb-4">
                            <div class="d-inline-block">
                                <span class="badge bg-<?= getStatusColor($tracking_result['order_status']) ?> status-badge">
                                    <i class="bi <?= getStatusIcon($tracking_result['order_status']) ?> me-1"></i>
                                    <?= strtoupper($tracking_result['order_status']) ?>
                                </span>
                            </div>
                            <h5 class="mt-3">Order #<?= htmlspecialchars($tracking_result['order_number']) ?></h5>
                            <p class="text-muted">
                                <i class="bi bi-calendar"></i> 
                                Placed on <?= date('F d, Y', strtotime($tracking_result['created_at'])) ?>
                            </p>
                        </div>
                        
                        <!-- Status Message -->
                        <div class="alert alert-<?= getStatusColor($tracking_result['order_status']) ?> text-center mb-4">
                            <i class="bi <?= getStatusIcon($tracking_result['order_status']) ?> fs-4 me-2"></i>
                            <strong><?= getStatusMessage($tracking_result['order_status']) ?></strong>
                        </div>
                        
                        <!-- Tracking Timeline -->
                        <div class="mb-5">
                            <h6 class="mb-3"><i class="bi bi-timeline"></i> Order Progress</h6>
                            <div class="d-flex justify-content-between">
                                <?php
                                $steps = [
                                    'pending' => ['label' => 'Order Placed', 'icon' => 'cart-check'],
                                    'processing' => ['label' => 'Processing', 'icon' => 'gear'],
                                    'shipped' => ['label' => 'Shipped', 'icon' => 'truck'],
                                    'delivered' => ['label' => 'Delivered', 'icon' => 'check-circle']
                                ];
                                $current_step_index = array_search($tracking_result['order_status'], array_keys($steps));
                                $step_keys = array_keys($steps);
                                ?>
                                
                                <?php foreach($steps as $key => $step): 
                                    $step_index = array_search($key, $step_keys);
                                    $is_completed = $step_index <= $current_step_index;
                                    $is_active = $step_index == $current_step_index;
                                ?>
                                <div class="track-step <?= $is_completed ? 'completed' : '' ?> <?= $is_active ? 'active' : '' ?>" style="flex: 1;">
                                    <?php if($step_index < count($steps) - 1): ?>
                                        <div class="track-line <?= $is_completed ? 'completed' : '' ?>"></div>
                                    <?php endif; ?>
                                    <div class="step-icon">
                                        <i class="bi bi-<?= $step['icon'] ?>"></i>
                                    </div>
                                    <div class="step-label small fw-bold">
                                        <?= $step['label'] ?>
                                    </div>
                                    <?php if($is_completed): ?>
                                        <div class="small text-success">
                                            <i class="bi bi-check-circle-fill"></i> Done
                                        </div>
                                    <?php elseif($is_active): ?>
                                        <div class="small text-warning">
                                            <i class="bi bi-hourglass-split"></i> In Progress
                                        </div>
                                    <?php else: ?>
                                        <div class="small text-muted">Pending</div>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <hr>
                        
                        <!-- Order Details -->
                        <div class="row mt-4">
                            <div class="col-md-6 mb-3">
                                <div class="card order-info-card h-100 border-0 bg-light">
                                    <div class="card-body">
                                        <h6 class="text-primary mb-3">
                                            <i class="bi bi-geo-alt"></i> Shipping Address
                                        </h6>
                                        <p class="mb-1"><?= nl2br(htmlspecialchars($tracking_result['address'])) ?></p>
                                        <p class="mb-0"><?= htmlspecialchars($tracking_result['city']) ?>, <?= htmlspecialchars($tracking_result['province']) ?></p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="card order-info-card h-100 border-0 bg-light">
                                    <div class="card-body">
                                        <h6 class="text-primary mb-3">
                                            <i class="bi bi-receipt"></i> Order Details
                                        </h6>
                                        <p class="mb-1">
                                            <strong>Total Amount:</strong><br>
                                            <span class="fs-4 fw-bold text-primary">₱<?= number_format($tracking_result['total'], 2) ?></span>
                                        </p>
                                        <p class="mb-1">
                                            <strong>Payment Method:</strong><br>
                                            <?php if ($tracking_result['payment_method'] == 'gcash'): ?>
                                                <span class="badge bg-info">GCash</span>
                                            <?php elseif ($tracking_result['payment_method'] == 'cod'): ?>
                                                <span class="badge bg-secondary">Cash on Delivery</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><?= strtoupper($tracking_result['payment_method']) ?></span>
                                            <?php endif; ?>
                                        </p>
                                        <?php if ($tracking_result['tracking_number']): ?>
                                        <p class="mb-0">
                                            <strong>Tracking Number:</strong><br>
                                            <code><?= htmlspecialchars($tracking_result['tracking_number']) ?></code>
                                        </p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Products List -->
                        <?php if ($tracking_result['products']): ?>
                        <div class="mt-3">
                            <h6 class="mb-2"><i class="bi bi-box-seam"></i> Products Ordered</h6>
                            <div class="bg-light p-3 rounded">
                                <p class="mb-0"><?= htmlspecialchars($tracking_result['products']) ?></p>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Action Buttons -->
                        <div class="text-center mt-4">
                            <a href="track.php" class="btn btn-outline-secondary">
                                <i class="bi bi-arrow-left"></i> Track Another Order
                            </a>
                            <a href="shop.php" class="btn btn-primary">
                                <i class="bi bi-shop"></i> Continue Shopping
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<footer class="bg-dark text-white-50 mt-5 py-3">
    <div class="container text-center">
        <small>&copy; 2025 HelmetShop - Safe Riding Starts Here</small>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>