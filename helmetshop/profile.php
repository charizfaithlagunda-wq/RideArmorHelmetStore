<?php
session_start();
require_once 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$message = '';
$message_type = '';

// Get user current information
$stmt = $conn->prepare("SELECT user_id, fullname, email, phone, role, created_at FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_data = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $fullname = trim($_POST['fullname']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    
    // Validation
    if (empty($fullname) || empty($email)) {
        $message = "Full name and email are required.";
        $message_type = "danger";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = "danger";
    } else {
        // Check if email already exists for another user
        $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        $check_stmt->bind_param("si", $email, $user_id);
        $check_stmt->execute();
        if ($check_stmt->get_result()->num_rows > 0) {
            $message = "Email address is already used by another account.";
            $message_type = "danger";
        } else {
            // Update user information
            $update_stmt = $conn->prepare("UPDATE users SET fullname = ?, email = ?, phone = ? WHERE user_id = ?");
            $update_stmt->bind_param("sssi", $fullname, $email, $phone, $user_id);
            
            if ($update_stmt->execute()) {
                // Update session variables
                $_SESSION['user_name'] = $fullname;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_phone'] = $phone;
                
                $message = "Profile updated successfully!";
                $message_type = "success";
                
                // Refresh user data
                $user_data['fullname'] = $fullname;
                $user_data['email'] = $email;
                $user_data['phone'] = $phone;
            } else {
                $message = "Failed to update profile. Please try again.";
                $message_type = "danger";
            }
            $update_stmt->close();
        }
        $check_stmt->close();
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Get current password hash
    $pass_stmt = $conn->prepare("SELECT password FROM users WHERE user_id = ?");
    $pass_stmt->bind_param("i", $user_id);
    $pass_stmt->execute();
    $current_hash = $pass_stmt->get_result()->fetch_assoc()['password'];
    $pass_stmt->close();
    
    // Validation
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $message = "Please fill in all password fields.";
        $message_type = "danger";
    } elseif (!password_verify($current_password, $current_hash)) {
        $message = "Current password is incorrect.";
        $message_type = "danger";
    } elseif (strlen($new_password) < 6) {
        $message = "New password must be at least 6 characters long.";
        $message_type = "danger";
    } elseif ($new_password !== $confirm_password) {
        $message = "New passwords do not match.";
        $message_type = "danger";
    } else {
        // Update password
        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
        $update_pass = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
        $update_pass->bind_param("si", $new_hash, $user_id);
        
        if ($update_pass->execute()) {
            $message = "Password changed successfully!";
            $message_type = "success";
        } else {
            $message = "Failed to change password. Please try again.";
            $message_type = "danger";
        }
        $update_pass->close();
    }
}

// Get user statistics
$stats = [];

// Total orders
$order_stmt = $conn->prepare("SELECT COUNT(*) as total_orders, SUM(total) as total_spent FROM orders WHERE customer_id = ?");
$order_stmt->bind_param("i", $user_id);
$order_stmt->execute();
$order_stats = $order_stmt->get_result()->fetch_assoc();
$stats['total_orders'] = $order_stats['total_orders'] ?? 0;
$stats['total_spent'] = $order_stats['total_spent'] ?? 0;
$order_stmt->close();

// Pending orders
$pending_stmt = $conn->prepare("SELECT COUNT(*) as pending FROM orders WHERE customer_id = ? AND order_status = 'pending'");
$pending_stmt->bind_param("i", $user_id);
$pending_stmt->execute();
$stats['pending_orders'] = $pending_stmt->get_result()->fetch_assoc()['pending'] ?? 0;
$pending_stmt->close();

// Completed orders
$completed_stmt = $conn->prepare("SELECT COUNT(*) as completed FROM orders WHERE customer_id = ? AND order_status = 'delivered'");
$completed_stmt->bind_param("i", $user_id);
$completed_stmt->execute();
$stats['completed_orders'] = $completed_stmt->get_result()->fetch_assoc()['completed'] ?? 0;
$completed_stmt->close();

// Cart items count
$stats['cart_items'] = get_cart_count($user_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .profile-header {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            color: white;
            padding: 40px 0;
            border-radius: 15px;
            margin-bottom: 30px;
        }
        .profile-avatar {
            width: 100px;
            height: 100px;
            background: #667eea;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 48px;
            color: white;
        }
        .stat-card {
            transition: transform 0.3s;
            cursor: pointer;
            border: none;
            border-radius: 10px;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .nav-pills .nav-link {
            color: #495057;
            border-radius: 10px;
            padding: 12px 20px;
            margin-bottom: 5px;
        }
        .nav-pills .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .nav-pills .nav-link i {
            margin-right: 10px;
        }
        .form-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        .btn-save {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 10px 30px;
        }
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
        }
    </style>
</head>
<body class="bg-light">

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <i class="bi bi-shield-shaded fs-3 me-2"></i>
            <span class="fw-bold fs-4">HelmetShop</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarContent">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarContent">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="shop.php">Shop</a></li>
                <li class="nav-item"><a class="nav-link" href="track.php">Track Order</a></li>
                <?php if ($user_role === 'admin'): ?>
                <li class="nav-item"><a class="nav-link" href="admin_dashboard.php">Admin Panel</a></li>
                <?php endif; ?>
            </ul>
            <div class="d-flex">
                <a href="my_orders.php" class="btn btn-outline-light me-2">
                    <i class="bi bi-box"></i> My Orders
                </a>
                <a href="cart.php" class="btn btn-outline-light position-relative me-2">
                    <i class="bi bi-cart"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                        <?= $stats['cart_items'] ?>
                    </span>
                </a>
                <div class="dropdown">
                    <button class="btn btn-outline-light dropdown-toggle" data-bs-toggle="dropdown">
                        <i class="bi bi-person"></i> <?= htmlspecialchars($_SESSION['user_name'] ?? 'Account') ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item active" href="profile.php">Profile</a></li>
                        <li><a class="dropdown-item" href="my_orders.php">My Orders</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php">Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</nav>

<div class="container my-5">
    <!-- Profile Header -->
    <div class="profile-header text-center">
        <div class="profile-avatar">
            <i class="bi bi-person-circle"></i>
        </div>
        <h2><?= htmlspecialchars($user_data['fullname']) ?></h2>
        <p class="mb-0">
            <i class="bi bi-envelope"></i> <?= htmlspecialchars($user_data['email']) ?>
            <?php if ($user_data['phone']): ?>
            | <i class="bi bi-phone"></i> <?= htmlspecialchars($user_data['phone']) ?>
            <?php endif; ?>
        </p>
        <p class="mt-2">
            <span class="badge bg-<?= $user_role == 'admin' ? 'danger' : 'info' ?>">
                <i class="bi bi-<?= $user_role == 'admin' ? 'shield-lock' : 'person' ?>"></i>
                <?= ucfirst($user_role) ?>
            </span>
            <span class="badge bg-secondary">
                <i class="bi bi-calendar"></i> Member since <?= date('M Y', strtotime($user_data['created_at'])) ?>
            </span>
        </p>
    </div>

    <!-- Alert Message -->
    <?php if ($message): ?>
        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
            <i class="bi bi-<?= $message_type == 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill' ?> me-2"></i>
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Sidebar Navigation -->
        <div class="col-md-3 mb-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="nav flex-column nav-pills p-3" role="tablist">
                        <a class="nav-link active" data-bs-toggle="pill" href="#profile-info">
                            <i class="bi bi-person"></i> Profile Information
                        </a>
                        <a class="nav-link" data-bs-toggle="pill" href="#change-password">
                            <i class="bi bi-key"></i> Change Password
                        </a>
                        <a class="nav-link" data-bs-toggle="pill" href="#order-stats">
                            <i class="bi bi-graph-up"></i> Order Statistics
                        </a>
                        <hr>
                        <a href="my_orders.php" class="nav-link">
                            <i class="bi bi-box"></i> My Orders
                        </a>
                        <a href="cart.php" class="nav-link">
                            <i class="bi bi-cart"></i> My Cart
                        </a>
                        <a href="logout.php" class="nav-link text-danger">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="col-md-9">
            <div class="tab-content">
                <!-- Profile Information Tab -->
                <div class="tab-pane fade show active" id="profile-info">
                    <div class="form-container">
                        <h4 class="mb-4">
                            <i class="bi bi-person-badge"></i> Profile Information
                        </h4>
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Full Name *</label>
                                    <input type="text" name="fullname" class="form-control" 
                                           value="<?= htmlspecialchars($user_data['fullname']) ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Email Address *</label>
                                    <input type="email" name="email" class="form-control" 
                                           value="<?= htmlspecialchars($user_data['email']) ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Phone Number</label>
                                    <input type="tel" name="phone" class="form-control" 
                                           value="<?= htmlspecialchars($user_data['phone'] ?? '') ?>">
                                    <small class="text-muted">Optional but recommended for delivery updates</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Account Type</label>
                                    <input type="text" class="form-control" 
                                           value="<?= ucfirst($user_role) ?>" disabled>
                                </div>
                            </div>
                            <hr>
                            <button type="submit" name="update_profile" class="btn btn-primary btn-save">
                                <i class="bi bi-save"></i> Save Changes
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Change Password Tab -->
                <div class="tab-pane fade" id="change-password">
                    <div class="form-container">
                        <h4 class="mb-4">
                            <i class="bi bi-key"></i> Change Password
                        </h4>
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label fw-bold">Current Password</label>
                                <input type="password" name="current_password" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">New Password</label>
                                <input type="password" name="new_password" class="form-control" required>
                                <small class="text-muted">Minimum 6 characters</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Confirm New Password</label>
                                <input type="password" name="confirm_password" class="form-control" required>
                            </div>
                            <hr>
                            <button type="submit" name="change_password" class="btn btn-primary btn-save">
                                <i class="bi bi-arrow-repeat"></i> Change Password
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Order Statistics Tab -->
                <div class="tab-pane fade" id="order-stats">
                    <div class="form-container">
                        <h4 class="mb-4">
                            <i class="bi bi-graph-up"></i> Order Statistics
                        </h4>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="stat-card card bg-primary text-white">
                                    <div class="card-body text-center">
                                        <i class="bi bi-box display-4"></i>
                                        <h2 class="mt-2"><?= $stats['total_orders'] ?></h2>
                                        <p class="mb-0">Total Orders</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="stat-card card bg-success text-white">
                                    <div class="card-body text-center">
                                        <i class="bi bi-cash-stack display-4"></i>
                                        <h2 class="mt-2">₱<?= number_format($stats['total_spent'], 2) ?></h2>
                                        <p class="mb-0">Total Spent</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="stat-card card bg-warning text-dark">
                                    <div class="card-body text-center">
                                        <i class="bi bi-hourglass-split display-4"></i>
                                        <h2 class="mt-2"><?= $stats['pending_orders'] ?></h2>
                                        <p class="mb-0">Pending Orders</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="stat-card card bg-info text-white">
                                    <div class="card-body text-center">
                                        <i class="bi bi-check-circle display-4"></i>
                                        <h2 class="mt-2"><?= $stats['completed_orders'] ?></h2>
                                        <p class="mb-0">Completed Orders</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mt-3 text-center">
                            <a href="my_orders.php" class="btn btn-outline-primary">
                                <i class="bi bi-list"></i> View All Orders
                            </a>
                            <a href="track.php" class="btn btn-outline-secondary">
                                <i class="bi bi-search"></i> Track an Order
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<footer class="bg-dark text-white-50 mt-5 py-4">
    <div class="container text-center">
        <small>&copy; 2025 HelmetShop - Safe Riding Starts Here</small>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>