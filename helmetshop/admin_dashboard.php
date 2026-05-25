<?php
session_start();
require_once 'db.php';

// Security check
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// ===================== STATISTICS =====================
// Total sales today
$salesToday = $conn->query("
    SELECT COALESCE(SUM(total), 0) as total FROM orders 
    WHERE order_status = 'delivered' 
    AND DATE(created_at) = CURDATE()
")->fetch_assoc()['total'];

// Total sales this month
$salesMonth = $conn->query("
    SELECT COALESCE(SUM(total), 0) as total FROM orders 
    WHERE order_status = 'delivered' 
    AND YEAR(created_at) = YEAR(CURDATE()) 
    AND MONTH(created_at) = MONTH(CURDATE())
")->fetch_assoc()['total'];

// Total orders
$totalOrders = $conn->query("SELECT COUNT(*) as count FROM orders")->fetch_assoc()['count'];

// Total customers
$totalCustomers = $conn->query("
    SELECT COUNT(*) as count FROM users WHERE role = 'customer'
")->fetch_assoc()['count'];

// Total products
$totalProducts = $conn->query("SELECT COUNT(*) as count FROM products")->fetch_assoc()['count'];

// Low stock products
$lowStock = $conn->query("
    SELECT COUNT(*) as count FROM products WHERE stock_quantity <= 10
")->fetch_assoc()['count'];

// Recent orders
$recentOrders = $conn->query("
    SELECT o.*, u.fullname as customer_name 
    FROM orders o
    JOIN users u ON o.customer_id = u.user_id
    ORDER BY o.created_at DESC 
    LIMIT 10
");

// Pending cancel requests
$pendingCancels = $conn->query("
    SELECT COUNT(*) as count FROM cancel_requests WHERE status = 'pending'
")->fetch_assoc()['count'];

// Get all users
$users = $conn->query("
    SELECT u.*, COUNT(o.order_id) as order_count 
    FROM users u
    LEFT JOIN orders o ON u.user_id = o.customer_id
    GROUP BY u.user_id
    ORDER BY u.created_at DESC
");

// Get all products with category and brand
$products = $conn->query("
    SELECT p.*, c.name as category_name, b.name as brand_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.category_id
    LEFT JOIN brands b ON p.brand_id = b.brand_id
    ORDER BY p.created_at DESC
");

// Get categories for dropdown
$categories = $conn->query("SELECT * FROM categories ORDER BY name");
$brands = $conn->query("SELECT * FROM brands ORDER BY name");

// Handle product deletion
if (isset($_POST['delete_product'])) {
    $product_id = intval($_POST['product_id']);
    $stmt = $conn->prepare("DELETE FROM products WHERE product_id = ?");
    $stmt->bind_param("i", $product_id);
    if ($stmt->execute()) {
        $_SESSION['success'] = "Product deleted successfully";
    }
    header("Location: admin_dashboard.php");
    exit();
}

// Handle user deletion
if (isset($_POST['delete_user'])) {
    $user_id = intval($_POST['user_id']);
    $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ? AND role != 'admin'");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    header("Location: admin_dashboard.php");
    exit();
}

// Handle category deletion
if (isset($_POST['delete_category'])) {
    $category_id = intval($_POST['category_id']);
    $stmt = $conn->prepare("DELETE FROM categories WHERE category_id = ?");
    $stmt->bind_param("i", $category_id);
    $stmt->execute();
    header("Location: admin_dashboard.php");
    exit();
}

// Handle brand deletion
if (isset($_POST['delete_brand'])) {
    $brand_id = intval($_POST['brand_id']);
    $stmt = $conn->prepare("DELETE FROM brands WHERE brand_id = ?");
    $stmt->bind_param("i", $brand_id);
    $stmt->execute();
    header("Location: admin_dashboard.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .stat-card {
            transition: transform 0.3s;
            cursor: pointer;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .sidebar {
            min-height: 100vh;
            background: #1a1a2e;
        }
        .sidebar .nav-link {
            color: #fff;
            padding: 12px 20px;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: #ff6b6b;
            color: white;
        }
        .sidebar .nav-link i {
            margin-right: 10px;
        }
        .main-content {
            background: #f8f9fa;
            min-height: 100vh;
        }
        .reason-text {
            max-width: 250px;
            word-wrap: break-word;
            white-space: normal;
        }
        .btn-group {
            gap: 5px;
        }
        .table-responsive {
            overflow-x: auto;
        }
    </style>
</head>
<body>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
        <div class="col-md-2 p-0 sidebar">
            <div class="text-center py-4">
                <h4 class="text-white">HelmetShop</h4>
                <small class="text-white-50">Admin Panel</small>
            </div>
            <nav class="nav flex-column">
                <a class="nav-link active" href="#dashboard" data-bs-toggle="tab">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>
                <a class="nav-link" href="#orders" data-bs-toggle="tab">
                    <i class="bi bi-box"></i> Orders
                </a>
                <a class="nav-link" href="#products" data-bs-toggle="tab">
                    <i class="bi bi-grid"></i> Products
                </a>
                <a class="nav-link" href="#users" data-bs-toggle="tab">
                    <i class="bi bi-people"></i> Users
                </a>
                <a class="nav-link" href="#categories" data-bs-toggle="tab">
                    <i class="bi bi-tags"></i> Categories
                </a>
                <a class="nav-link" href="#brands" data-bs-toggle="tab">
                    <i class="bi bi-building"></i> Brands
                </a>
                <a class="nav-link" href="#cancellations" data-bs-toggle="tab">
                    <i class="bi bi-x-circle"></i> Cancellations
                    <?php if ($pendingCancels > 0): ?>
                        <span class="badge bg-warning ms-2"><?= $pendingCancels ?></span>
                    <?php endif; ?>
                </a>
                <hr class="border-secondary">
                <a class="nav-link" href="index.php">
                    <i class="bi bi-house"></i> View Store
                </a>
                <a class="nav-link text-danger" href="logout.php">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
            </nav>
        </div>

        <!-- Main Content -->
        <div class="col-md-10 main-content">
            <div class="tab-content p-4">
                
                <!-- Dashboard Tab -->
                <div class="tab-pane fade show active" id="dashboard">
                    <h2 class="mb-4">Dashboard Overview</h2>
                    
                    <!-- Alert Messages -->
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="bi bi-check-circle-fill me-2"></i>
                            <?= $_SESSION['success']; unset($_SESSION['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <?= $_SESSION['error']; unset($_SESSION['error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3 mb-3">
                            <div class="card stat-card bg-primary text-white">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <h6 class="mb-0">Today's Sales</h6>
                                            <h3 class="mt-2">₱<?= number_format($salesToday, 2) ?></h3>
                                        </div>
                                        <i class="bi bi-cash-stack fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="card stat-card bg-success text-white">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <h6 class="mb-0">Monthly Sales</h6>
                                            <h3 class="mt-2">₱<?= number_format($salesMonth, 2) ?></h3>
                                        </div>
                                        <i class="bi bi-calendar-month fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="card stat-card bg-info text-white">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <h6 class="mb-0">Total Orders</h6>
                                            <h3 class="mt-2"><?= $totalOrders ?></h3>
                                        </div>
                                        <i class="bi bi-box fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="card stat-card bg-warning text-dark">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <h6 class="mb-0">Low Stock Alert</h6>
                                            <h3 class="mt-2"><?= $lowStock ?></h3>
                                        </div>
                                        <i class="bi bi-exclamation-triangle fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-8">
                            <div class="card shadow-sm">
                                <div class="card-header">
                                    <h5 class="mb-0">Recent Orders</h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Order #</th>
                                                    <th>Customer</th>
                                                    <th>Total</th>
                                                    <th>Status</th>
                                                    <th>Date</th>
                                                    <th>Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php while ($order = $recentOrders->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?= $order['order_number'] ?></td>
                                                    <td><?= htmlspecialchars($order['customer_name']) ?></td>
                                                    <td>₱<?= number_format($order['total'], 2) ?></td>
                                                    <td>
                                                        <span class="badge bg-<?= 
                                                            $order['order_status'] == 'delivered' ? 'success' :
                                                            ($order['order_status'] == 'cancelled' ? 'danger' :
                                                            ($order['order_status'] == 'shipped' ? 'info' : 'warning'))
                                                        ?>">
                                                            <?= ucfirst($order['order_status']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= date('M d, Y', strtotime($order['created_at'])) ?></td>
                                                    <td>
                                                        <a href="admin_order_view.php?id=<?= $order['order_id'] ?>" class="btn btn-sm btn-primary">View</a>
                                                    </td>
                                                </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card shadow-sm">
                                <div class="card-header">
                                    <h5 class="mb-0">Quick Stats</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label>Total Customers</label>
                                        <h4><?= $totalCustomers ?></h4>
                                    </div>
                                    <div class="mb-3">
                                        <label>Total Products</label>
                                        <h4><?= $totalProducts ?></h4>
                                    </div>
                                    <div class="mb-3">
                                        <label>Pending Cancellations</label>
                                        <h4 class="text-warning"><?= $pendingCancels ?></h4>
                                    </div>
                                    <a href="#products" class="btn btn-primary w-100 mb-2" data-bs-toggle="tab">
                                        <i class="bi bi-plus-circle"></i> Add New Product
                                    </a>
                                    <a href="#orders" class="btn btn-outline-primary w-100" data-bs-toggle="tab">
                                        <i class="bi bi-list"></i> View All Orders
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Orders Tab -->
                <div class="tab-pane fade" id="orders">
                    <h2 class="mb-4">Manage Orders</h2>
                    <?php
                    $allOrders = $conn->query("
                        SELECT o.*, u.fullname as customer_name 
                        FROM orders o
                        JOIN users u ON o.customer_id = u.user_id
                        ORDER BY o.created_at DESC
                    ");
                    ?>
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover" id="ordersTable">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Order #</th>
                                            <th>Customer</th>
                                            <th>Total</th>
                                            <th>Payment</th>
                                            <th>Status</th>
                                            <th>Date</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($order = $allOrders->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= $order['order_number'] ?></td>
                                            <td><?= htmlspecialchars($order['customer_name']) ?></td>
                                            <td>₱<?= number_format($order['total'], 2) ?></td>
                                            <td><?= ucfirst($order['payment_method']) ?></td>
                                            <td>
                                                <select class="form-select form-select-sm status-update" data-order="<?= $order['order_id'] ?>" style="width: 130px;">
                                                    <option value="pending" <?= $order['order_status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                                                    <option value="processing" <?= $order['order_status'] == 'processing' ? 'selected' : '' ?>>Processing</option>
                                                    <option value="shipped" <?= $order['order_status'] == 'shipped' ? 'selected' : '' ?>>Shipped</option>
                                                    <option value="delivered" <?= $order['order_status'] == 'delivered' ? 'selected' : '' ?>>Delivered</option>
                                                    <option value="cancelled" <?= $order['order_status'] == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                </select>
                                            </td>
                                            <td><?= date('M d, Y', strtotime($order['created_at'])) ?></td>
                                            <td>
                                                <a href="admin_order_view.php?id=<?= $order['order_id'] ?>" class="btn btn-sm btn-primary">View</a>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Products Tab -->
                <div class="tab-pane fade" id="products">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2>Manage Products</h2>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">
                            <i class="bi bi-plus-circle"></i> Add Product
                        </button>
                    </div>
                    
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>ID</th>
                                            <th>Image</th>
                                            <th>Name</th>
                                            <th>Category</th>
                                            <th>Brand</th>
                                            <th>Price</th>
                                            <th>Stock</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($product = $products->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= $product['product_id'] ?></td>
                                            <td>
                                                <img src="<?= htmlspecialchars($product['image']) ?>" width="50" height="50" style="object-fit: cover;">
                                            </td>
                                            <td><?= htmlspecialchars($product['name']) ?></td>
                                            <td><?= htmlspecialchars($product['category_name'] ?? 'Uncategorized') ?></td>
                                            <td><?= htmlspecialchars($product['brand_name'] ?? 'Unbranded') ?></td>
                                            <td>₱<?= number_format($product['price'], 2) ?></td>
                                            <td>
                                                <span class="badge bg-<?= $product['stock_quantity'] > 10 ? 'success' : ($product['stock_quantity'] > 0 ? 'warning' : 'danger') ?>">
                                                    <?= $product['stock_quantity'] ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-warning edit-product" 
                                                        data-id="<?= $product['product_id'] ?>"
                                                        data-name="<?= htmlspecialchars($product['name']) ?>"
                                                        data-price="<?= $product['price'] ?>"
                                                        data-stock="<?= $product['stock_quantity'] ?>"
                                                        data-description="<?= htmlspecialchars($product['description']) ?>"
                                                        data-category="<?= $product['category_id'] ?>"
                                                        data-brand="<?= $product['brand_id'] ?>"
                                                        data-featured="<?= $product['featured'] ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this product?')">
                                                    <input type="hidden" name="product_id" value="<?= $product['product_id'] ?>">
                                                    <button type="submit" name="delete_product" class="btn btn-sm btn-danger">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            <td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Users Tab -->
                <div class="tab-pane fade" id="users">
                    <h2 class="mb-4">Manage Users</h2>
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>ID</th>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Phone</th>
                                            <th>Role</th>
                                            <th>Orders</th>
                                            <th>Joined</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($user = $users->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= $user['user_id'] ?></td>
                                            <td><?= htmlspecialchars($user['fullname']) ?></td>
                                            <td><?= htmlspecialchars($user['email']) ?></td>
                                            <td><?= htmlspecialchars($user['phone'] ?? 'N/A') ?></td>
                                            <td>
                                                <span class="badge bg-<?= $user['role'] == 'admin' ? 'danger' : 'info' ?>">
                                                    <?= ucfirst($user['role']) ?>
                                                </span>
                                            </td>
                                            <td><?= $user['order_count'] ?></td>
                                            <td><?= date('M d, Y', strtotime($user['created_at'])) ?></td>
                                            <td>
                                                <?php if ($user['role'] != 'admin'): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this user?')">
                                                    <input type="hidden" name="user_id" value="<?= $user['user_id'] ?>">
                                                    <button type="submit" name="delete_user" class="btn btn-sm btn-danger">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                            <tr>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Categories Tab -->
                <div class="tab-pane fade" id="categories">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2>Categories</h2>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                            <i class="bi bi-plus-circle"></i> Add Category
                        </button>
                    </div>
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>ID</th>
                                            <th>Name</th>
                                            <th>Description</th>
                                            <th>Products</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $categories_list = $conn->query("
                                            SELECT c.*, COUNT(p.product_id) as product_count 
                                            FROM categories c
                                            LEFT JOIN products p ON c.category_id = p.category_id
                                            GROUP BY c.category_id
                                            ORDER BY c.name
                                        ");
                                        while ($cat = $categories_list->fetch_assoc()):
                                        ?>
                                        <tr>
                                            <td><?= $cat['category_id'] ?></td>
                                            <td><?= htmlspecialchars($cat['name']) ?></td>
                                            <td><?= htmlspecialchars($cat['description'] ?? '') ?></td>
                                            <td><?= $cat['product_count'] ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-warning edit-category" data-id="<?= $cat['category_id'] ?>" data-name="<?= htmlspecialchars($cat['name']) ?>" data-desc="<?= htmlspecialchars($cat['description'] ?? '') ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <?php if ($cat['product_count'] == 0): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this category?')">
                                                    <input type="hidden" name="category_id" value="<?= $cat['category_id'] ?>">
                                                    <button type="submit" name="delete_category" class="btn btn-sm btn-danger">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Brands Tab -->
                <div class="tab-pane fade" id="brands">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2>Brands</h2>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addBrandModal">
                            <i class="bi bi-plus-circle"></i> Add Brand
                        </button>
                    </div>
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>ID</th>
                                            <th>Name</th>
                                            <th>Products</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $brands_list = $conn->query("
                                            SELECT b.*, COUNT(p.product_id) as product_count 
                                            FROM brands b
                                            LEFT JOIN products p ON b.brand_id = p.brand_id
                                            GROUP BY b.brand_id
                                            ORDER BY b.name
                                        ");
                                        while ($brand = $brands_list->fetch_assoc()):
                                        ?>
                                        <tr>
                                            <td><?= $brand['brand_id'] ?></td>
                                            <td><?= htmlspecialchars($brand['name']) ?></td>
                                            <td><?= $brand['product_count'] ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-warning edit-brand" data-id="<?= $brand['brand_id'] ?>" data-name="<?= htmlspecialchars($brand['name']) ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <?php if ($brand['product_count'] == 0): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this brand?')">
                                                    <input type="hidden" name="brand_id" value="<?= $brand['brand_id'] ?>">
                                                    <button type="submit" name="delete_brand" class="btn btn-sm btn-danger">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Cancellations Tab - FIXED AND UPDATED -->
                <div class="tab-pane fade" id="cancellations">
                    <h2 class="mb-4">Cancel Requests</h2>
                    
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="bi bi-check-circle-fill me-2"></i>
                            <?= $_SESSION['success']; unset($_SESSION['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <?= $_SESSION['error']; unset($_SESSION['error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php
                    $cancelRequests = $conn->query("
                        SELECT cr.*, o.order_number, o.total, o.order_status as current_order_status, u.fullname, u.email
                        FROM cancel_requests cr
                        JOIN orders o ON cr.order_id = o.order_id
                        JOIN users u ON cr.customer_id = u.user_id
                        ORDER BY 
                            CASE cr.status 
                                WHEN 'pending' THEN 1 
                                WHEN 'approved' THEN 2 
                                WHEN 'rejected' THEN 3 
                            END,
                            cr.created_at DESC
                    ");
                    
                    $pending_count = 0;
                    $total_requests = 0;
                    ?>
                    
                    <div class="card shadow-sm">
                        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-x-circle"></i> Cancellation Requests</h5>
                            <?php if ($pendingCancels > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $pendingCancels ?> Pending</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Order #</th>
                                            <th>Customer</th>
                                            <th>Total</th>
                                            <th>Reason</th>
                                            <th>Status</th>
                                            <th>Requested Date</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($cancelRequests && $cancelRequests->num_rows > 0): ?>
                                            <?php while ($request = $cancelRequests->fetch_assoc()): 
                                                $total_requests++;
                                                if ($request['status'] == 'pending') $pending_count++;
                                                $row_class = $request['status'] == 'pending' ? 'table-warning' : ($request['status'] == 'approved' ? 'table-success' : 'table-danger');
                                            ?>
                                                <tr class="<?= $row_class ?>">
                                                    <td class="align-middle">
                                                        <strong>#<?= htmlspecialchars($request['order_number']) ?></strong>
                                                        <?php if ($request['current_order_status'] == 'cancelled'): ?>
                                                            <br><span class="badge bg-danger">Order Cancelled</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="align-middle">
                                                        <?= htmlspecialchars($request['fullname']) ?><br>
                                                        <small class="text-muted"><?= htmlspecialchars($request['email']) ?></small>
                                                    </td>
                                                    <td class="text-nowrap align-middle">
                                                        <strong class="text-primary">₱<?= number_format($request['total'], 2) ?></strong>
                                                    </td>
                                                    <td class="align-middle">
                                                        <div class="reason-text">
                                                            <small><?= nl2br(htmlspecialchars($request['reason'] ?? 'No reason provided')) ?></small>
                                                        </div>
                                                    </td>
                                                    <td class="text-center align-middle">
                                                        <?php if ($request['status'] == 'pending'): ?>
                                                            <span class="badge bg-warning text-dark">
                                                                <i class="bi bi-clock-history"></i> Pending
                                                            </span>
                                                        <?php elseif ($request['status'] == 'approved'): ?>
                                                            <span class="badge bg-success">
                                                                <i class="bi bi-check-circle"></i> Approved
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge bg-danger">
                                                                <i class="bi bi-x-circle"></i> Rejected
                                                            </span>
                                                        <?php endif; ?>
                                                        <?php if ($request['processed_at']): ?>
                                                            <br><small class="text-muted"><?= date('M d, H:i', strtotime($request['processed_at'])) ?></small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-nowrap align-middle">
                                                        <small><?= date('M d, Y H:i', strtotime($request['created_at'])) ?></small>
                                                    </td>
                                                    <td class="text-nowrap align-middle">
                                                        <?php if ($request['status'] == 'pending'): ?>
                                                            <div class="btn-group" role="group">
                                                                <a href="handle_cancel.php?id=<?= $request['cancel_id'] ?>&action=approve" 
                                                                   class="btn btn-success btn-sm"
                                                                   onclick="return confirm('Approve this cancellation request?\n\nOrder: <?= htmlspecialchars($request['order_number']) ?>\nCustomer: <?= htmlspecialchars($request['fullname']) ?>\nAmount: ₱<?= number_format($request['total'], 2) ?>\n\nThis will cancel the order and notify the customer.')">
                                                                    <i class="bi bi-check-lg"></i> Approve
                                                                </a>
                                                                <a href="handle_cancel.php?id=<?= $request['cancel_id'] ?>&action=reject" 
                                                                   class="btn btn-danger btn-sm"
                                                                   onclick="return confirm('Reject this cancellation request?\n\nOrder: <?= htmlspecialchars($request['order_number']) ?>\nCustomer: <?= htmlspecialchars($request['fullname']) ?>\n\nThis will keep the order active and notify the customer.')">
                                                                    <i class="bi bi-x-lg"></i> Reject
                                                                </a>
                                                            </div>
                                                        <?php elseif ($request['status'] == 'approved'): ?>
                                                            <span class="badge bg-success">Processed</span>
                                                            <br>
                                                            <a href="admin_order_view.php?id=<?= $request['order_id'] ?>" class="btn btn-sm btn-outline-primary mt-1">
                                                                <i class="bi bi-eye"></i> View Order
                                                            </a>
                                                        <?php elseif ($request['status'] == 'rejected'): ?>
                                                            <span class="badge bg-danger">Processed</span>
                                                            <br>
                                                            <a href="admin_order_view.php?id=<?= $request['order_id'] ?>" class="btn btn-sm btn-outline-primary mt-1">
                                                                <i class="bi bi-eye"></i> View Order
                                                            </a>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="7" class="text-center text-muted py-4">
                                                    <i class="bi bi-inbox fs-1"></i>
                                                    <p class="mt-2">No cancellation requests found.</p>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                    <?php if ($total_requests > 0): ?>
                                    <tfoot class="table-light">
                                        <tr>
                                            <td colspan="7">
                                                <div class="d-flex justify-content-between">
                                                    <span><strong>Total Requests:</strong> <?= $total_requests ?></span>
                                                    <span><strong>Pending:</strong> <span class="text-warning"><?= $pending_count ?></span></span>
                                                    <span><strong>Approved:</strong> <span class="text-success"><?= $total_requests - $pending_count ?></span></span>
                                                </div>
                                            </td>
                                        </tr>
                                    </tfoot>
                                    <?php endif; ?>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-3 alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        <strong>Note:</strong> 
                        <ul class="mb-0 mt-1">
                            <li><strong>Approve</strong> - Cancels the order and notifies the customer.</li>
                            <li><strong>Reject</strong> - Keeps the order active and notifies the customer.</li>
                            <li>Once approved or rejected, the request cannot be changed.</li>
                        </ul>
                    </div>
                </div>
                
            </div>
        </div>
    </div>
</div>

<!-- Add Product Modal -->
<div class="modal fade" id="addProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="admin_add_product.php" method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Product Name</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Price (₱)</label>
                            <input type="number" name="price" step="0.01" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Category</label>
                            <select name="category_id" class="form-select" required>
                                <option value="">Select Category</option>
                                <?php 
                                $cats = $conn->query("SELECT * FROM categories ORDER BY name");
                                while($cat = $cats->fetch_assoc()): ?>
                                <option value="<?= $cat['category_id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Brand</label>
                            <select name="brand_id" class="form-select" required>
                                <option value="">Select Brand</option>
                                <?php 
                                $brands_list = $conn->query("SELECT * FROM brands ORDER BY name");
                                while($brand = $brands_list->fetch_assoc()): ?>
                                <option value="<?= $brand['brand_id'] ?>"><?= htmlspecialchars($brand['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Stock Quantity</label>
                            <input type="number" name="stock_quantity" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Product Image</label>
                            <input type="file" name="image" class="form-control" accept="image/*" required>
                        </div>
                        <div class="col-12 mb-3">
                            <label>Description</label>
                            <textarea name="description" class="form-control" rows="4" required></textarea>
                        </div>
                        <div class="col-12 mb-3">
                            <div class="form-check">
                                <input type="checkbox" name="featured" value="1" class="form-check-input">
                                <label class="form-check-label">Featured Product</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Product Modal -->
<div class="modal fade" id="editProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="admin_edit_product.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="product_id" id="edit_product_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Product Name</label>
                            <input type="text" name="name" id="edit_product_name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Price (₱)</label>
                            <input type="number" name="price" id="edit_product_price" step="0.01" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Category</label>
                            <select name="category_id" id="edit_product_category" class="form-select" required>
                                <?php 
                                $cats = $conn->query("SELECT * FROM categories ORDER BY name");
                                while($cat = $cats->fetch_assoc()): ?>
                                <option value="<?= $cat['category_id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Brand</label>
                            <select name="brand_id" id="edit_product_brand" class="form-select" required>
                                <?php 
                                $brands_list = $conn->query("SELECT * FROM brands ORDER BY name");
                                while($brand = $brands_list->fetch_assoc()): ?>
                                <option value="<?= $brand['brand_id'] ?>"><?= htmlspecialchars($brand['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Stock Quantity</label>
                            <input type="number" name="stock_quantity" id="edit_product_stock" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>New Image (optional)</label>
                            <input type="file" name="image" class="form-control" accept="image/*">
                        </div>
                        <div class="col-12 mb-3">
                            <label>Description</label>
                            <textarea name="description" id="edit_product_description" class="form-control" rows="4" required></textarea>
                        </div>
                        <div class="col-12 mb-3">
                            <div class="form-check">
                                <input type="checkbox" name="featured" value="1" id="edit_product_featured" class="form-check-input">
                                <label class="form-check-label">Featured Product</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    // Update order status via AJAX
    $('.status-update').change(function() {
        let orderId = $(this).data('order');
        let status = $(this).val();
        
        $.ajax({
            url: 'api/update_order_status.php',
            method: 'POST',
            data: { order_id: orderId, status: status },
            success: function(response) {
                location.reload();
            },
            error: function() {
                alert('Failed to update order status');
            }
        });
    });
    
    // Edit product modal population
    $('.edit-product').click(function() {
        $('#editProductModal').modal('show');
        $('#edit_product_id').val($(this).data('id'));
        $('#edit_product_name').val($(this).data('name'));
        $('#edit_product_price').val($(this).data('price'));
        $('#edit_product_stock').val($(this).data('stock'));
        $('#edit_product_description').val($(this).data('description'));
        $('#edit_product_category').val($(this).data('category'));
        $('#edit_product_brand').val($(this).data('brand'));
        $('#edit_product_featured').prop('checked', $(this).data('featured') == 1);
    });
    
    // Edit category modal
    $('.edit-category').click(function() {
        $('#editCategoryModal').modal('show');
        $('#edit_category_id').val($(this).data('id'));
        $('#edit_category_name').val($(this).data('name'));
        $('#edit_category_desc').val($(this).data('desc'));
    });
    
    // Edit brand modal
    $('.edit-brand').click(function() {
        $('#editBrandModal').modal('show');
        $('#edit_brand_id').val($(this).data('id'));
        $('#edit_brand_name').val($(this).data('name'));
    });
});
</script>

<!-- Edit Category Modal -->
<div class="modal fade" id="editCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="admin_edit_category.php" method="POST">
                <input type="hidden" name="category_id" id="edit_category_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Category Name</label>
                        <input type="text" name="name" id="edit_category_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" id="edit_category_desc" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_category" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Brand Modal -->
<div class="modal fade" id="editBrandModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="admin_edit_brand.php" method="POST">
                <input type="hidden" name="brand_id" id="edit_brand_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Brand</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Brand Name</label>
                        <input type="text" name="name" id="edit_brand_name" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_brand" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal fade" id="addCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="admin_add_category.php" method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Add Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Category Name</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_category" class="btn btn-primary">Add Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Brand Modal -->
<div class="modal fade" id="addBrandModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="admin_add_brand.php" method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Add Brand</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Brand Name</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_brand" class="btn btn-primary">Add Brand</button>
                </div>
            </form>
        </div>
    </div>
</div>

</body>
</html>