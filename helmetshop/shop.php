<?php
session_start();
require_once 'db.php';

$cartCount = isset($_SESSION['user_id']) ? get_cart_count($_SESSION['user_id']) : 0;

// Get filter parameters
$category = isset($_GET['category']) ? intval($_GET['category']) : null;
$brand = isset($_GET['brand']) ? intval($_GET['brand']) : null;
$min_price = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? floatval($_GET['min_price']) : 0;
$max_price = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? floatval($_GET['max_price']) : 999999;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 12;
$offset = ($page - 1) * $limit;

// Build query
$query = "
    SELECT p.*, c.name as category_name, b.name as brand_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.category_id
    LEFT JOIN brands b ON p.brand_id = b.brand_id
    WHERE 1=1
";
$params = [];
$types = "";

// Price range
if ($min_price > 0 && $max_price < 999999) {
    $query .= " AND p.price BETWEEN ? AND ?";
    $params[] = $min_price;
    $params[] = $max_price;
    $types .= "dd";
} elseif ($min_price > 0) {
    $query .= " AND p.price >= ?";
    $params[] = $min_price;
    $types .= "d";
} elseif ($max_price < 999999) {
    $query .= " AND p.price <= ?";
    $params[] = $max_price;
    $types .= "d";
}

// Category filter
if ($category) {
    $query .= " AND p.category_id = ?";
    $params[] = $category;
    $types .= "i";
}

// Brand filter
if ($brand) {
    $query .= " AND p.brand_id = ?";
    $params[] = $brand;
    $types .= "i";
}

// Search filter
if (!empty($search)) {
    $query .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ss";
}

// Sorting
switch($sort) {
    case 'price_low':
        $query .= " ORDER BY p.price ASC";
        break;
    case 'price_high':
        $query .= " ORDER BY p.price DESC";
        break;
    case 'name_asc':
        $query .= " ORDER BY p.name ASC";
        break;
    default:
        $query .= " ORDER BY p.created_at DESC";
}

$query .= " LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;
$types .= "ii";

// Execute main query
if (!empty($params)) {
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $products = $stmt->get_result();
} else {
    // No filters, simple query without bind params
    $simple_query = str_replace("WHERE 1=1", "", $query);
    $simple_query = preg_replace('/AND.*?\?/', '', $simple_query);
    $simple_query = str_replace("LIMIT ? OFFSET ?", "LIMIT $limit OFFSET $offset", $simple_query);
    $products = $conn->query($simple_query);
}

// Get total count for pagination - build count query carefully
$count_query = "SELECT COUNT(*) as total FROM products p WHERE 1=1";
$count_params = [];
$count_types = "";

if ($min_price > 0 && $max_price < 999999) {
    $count_query .= " AND p.price BETWEEN ? AND ?";
    $count_params[] = $min_price;
    $count_params[] = $max_price;
    $count_types .= "dd";
} elseif ($min_price > 0) {
    $count_query .= " AND p.price >= ?";
    $count_params[] = $min_price;
    $count_types .= "d";
} elseif ($max_price < 999999) {
    $count_query .= " AND p.price <= ?";
    $count_params[] = $max_price;
    $count_types .= "d";
}

if ($category) {
    $count_query .= " AND p.category_id = ?";
    $count_params[] = $category;
    $count_types .= "i";
}

if ($brand) {
    $count_query .= " AND p.brand_id = ?";
    $count_params[] = $brand;
    $count_types .= "i";
}

if (!empty($search)) {
    $count_query .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $search_term = "%$search%";
    $count_params[] = $search_term;
    $count_params[] = $search_term;
    $count_types .= "ss";
}

// Execute count query
if (!empty($count_params)) {
    $stmt = $conn->prepare($count_query);
    $stmt->bind_param($count_types, ...$count_params);
    $stmt->execute();
    $total_products = $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
} else {
    $result = $conn->query("SELECT COUNT(*) as total FROM products");
    $total_products = $result->fetch_assoc()['total'];
}

$total_pages = ceil($total_products / $limit);

// Get all categories and brands for filters
$categories = $conn->query("SELECT * FROM categories ORDER BY name");
$brands = $conn->query("SELECT * FROM brands ORDER BY name");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop - Premium Helmets</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .product-card {
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        .filter-sidebar {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            position: sticky;
            top: 80px;
        }
        .price-range {
            width: 100%;
        }
        .btn-outline-light {
            color: white;
            border-color: rgba(255,255,255,0.3);
        }
        .btn-outline-light:hover {
            background: rgba(255,255,255,0.1);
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
                <li class="nav-item"><a class="nav-link active" href="shop.php">Shop</a></li>
                <li class="nav-item"><a class="nav-link" href="track.php">Track Order</a></li>
            </ul>
            <div class="d-flex">
                <?php if (isset($_SESSION['user_id'])): ?>
                <a href="my_orders.php" class="btn btn-outline-light me-2">
                    <i class="bi bi-box"></i> My Orders
                </a>
                <a href="cart.php" class="btn btn-outline-light position-relative me-2">
                    <i class="bi bi-cart"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                        <?= $cartCount ?>
                    </span>
                </a>
                <div class="dropdown">
                    <button class="btn btn-outline-light dropdown-toggle" data-bs-toggle="dropdown">
                        <i class="bi bi-person"></i> <?= htmlspecialchars($_SESSION['user_name'] ?? 'Account') ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="profile.php">Profile</a></li>
                        <li><a class="dropdown-item" href="my_orders.php">My Orders</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php">Logout</a></li>
                    </ul>
                </div>
                <?php else: ?>
                <a href="login.php" class="btn btn-outline-light me-2">Login</a>
                <a href="register.php" class="btn btn-primary">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<div class="container my-5">
    <div class="row">
        <!-- Filters Sidebar -->
        <div class="col-md-3 mb-4">
            <div class="filter-sidebar">
                <h5 class="mb-3">
                    <i class="bi bi-funnel"></i> Filters
                </h5>
                
                <form method="GET" action="shop.php" id="filterForm">
                    <!-- Search -->
                    <div class="mb-3">
                        <label class="form-label">Search</label>
                        <div class="input-group">
                            <input type="text" name="search" class="form-control" 
                                   value="<?= htmlspecialchars($search) ?>" 
                                   placeholder="Search helmets...">
                            <?php if (!empty($search)): ?>
                            <a href="shop.php" class="btn btn-outline-secondary">
                                <i class="bi bi-x"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Categories -->
                    <div class="mb-3">
                        <label class="form-label">Categories</label>
                        <select name="category" class="form-select" onchange="this.form.submit()">
                            <option value="">All Categories</option>
                            <?php 
                            $categories->data_seek(0);
                            while($cat = $categories->fetch_assoc()): 
                            ?>
                            <option value="<?= $cat['category_id'] ?>" <?= $category == $cat['category_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat['name']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <!-- Brands -->
                    <div class="mb-3">
                        <label class="form-label">Brands</label>
                        <select name="brand" class="form-select" onchange="this.form.submit()">
                            <option value="">All Brands</option>
                            <?php 
                            $brands->data_seek(0);
                            while($br = $brands->fetch_assoc()): 
                            ?>
                            <option value="<?= $br['brand_id'] ?>" <?= $brand == $br['brand_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($br['name']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <!-- Price Range -->
                    <div class="mb-3">
                        <label class="form-label">Price Range</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="number" name="min_price" class="form-control" 
                                       placeholder="Min" value="<?= $min_price > 0 ? $min_price : '' ?>">
                            </div>
                            <div class="col-6">
                                <input type="number" name="max_price" class="form-control" 
                                       placeholder="Max" value="<?= $max_price < 999999 ? $max_price : '' ?>">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sort -->
                    <div class="mb-3">
                        <label class="form-label">Sort By</label>
                        <select name="sort" class="form-select" onchange="this.form.submit()">
                            <option value="newest" <?= $sort == 'newest' ? 'selected' : '' ?>>Newest First</option>
                            <option value="price_low" <?= $sort == 'price_low' ? 'selected' : '' ?>>Price: Low to High</option>
                            <option value="price_high" <?= $sort == 'price_high' ? 'selected' : '' ?>>Price: High to Low</option>
                            <option value="name_asc" <?= $sort == 'name_asc' ? 'selected' : '' ?>>Name: A to Z</option>
                        </select>
                    </div>
                    
                    <input type="hidden" name="page" value="1">
                    
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search"></i> Apply Filters
                    </button>
                    <a href="shop.php" class="btn btn-secondary w-100 mt-2">
                        <i class="bi bi-arrow-repeat"></i> Reset
                    </a>
                </form>
            </div>
        </div>
        
        <!-- Products Grid -->
        <div class="col-md-9">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h4>
                    <i class="bi bi-grid"></i> 
                    <?= number_format($total_products) ?> Products Found
                </h4>
                <?php if ($total_products > 0): ?>
                <div class="dropdown">
                    <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                        <i class="bi bi-sort-down"></i> Sort: 
                        <?= 
                            $sort == 'newest' ? 'Newest' :
                            ($sort == 'price_low' ? 'Price Low-High' :
                            ($sort == 'price_high' ? 'Price High-Low' : 'Name A-Z'))
                        ?>
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['sort' => 'newest', 'page' => 1])) ?>">Newest First</a></li>
                        <li><a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['sort' => 'price_low', 'page' => 1])) ?>">Price: Low to High</a></li>
                        <li><a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['sort' => 'price_high', 'page' => 1])) ?>">Price: High to Low</a></li>
                        <li><a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['sort' => 'name_asc', 'page' => 1])) ?>">Name: A to Z</a></li>
                    </ul>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if ($products && $products->num_rows > 0): ?>
            <div class="row g-4">
                <?php while($product = $products->fetch_assoc()): ?>
                <div class="col-12 col-sm-6 col-lg-4">
                    <div class="card product-card h-100 border-0 shadow-sm">
                        <div class="position-relative">
                            <img src="<?= htmlspecialchars($product['image']) ?>" 
                                 class="card-img-top" 
                                 alt="<?= htmlspecialchars($product['name']) ?>" 
                                 style="height: 200px; object-fit: cover;">
                            <?php if ($product['featured']): ?>
                            <span class="badge bg-danger position-absolute top-0 end-0 m-2">Featured</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <small class="text-muted">
                                <i class="bi bi-building"></i> <?= htmlspecialchars($product['brand_name'] ?? 'Generic') ?>
                            </small>
                            <h5 class="card-title mt-1"><?= htmlspecialchars($product['name']) ?></h5>
                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <p class="card-text text-primary fw-bold fs-5 mb-0">
                                    ₱<?= number_format($product['price'], 2) ?>
                                </p>
                                <?php if ($product['stock_quantity'] <= 0): ?>
                                    <span class="badge bg-secondary">Out of Stock</span>
                                <?php elseif ($product['stock_quantity'] < 5): ?>
                                    <span class="badge bg-warning">Low Stock</span>
                                <?php endif; ?>
                            </div>
                            <a href="product.php?id=<?= $product['product_id'] ?>" class="btn btn-outline-primary w-100 mt-3">
                                <i class="bi bi-eye"></i> View Details
                            </a>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <nav class="mt-5">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                            <i class="bi bi-chevron-left"></i> Previous
                        </a>
                    </li>
                    <?php endif; ?>
                    
                    <?php 
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    if ($start_page > 1): ?>
                        <li class="page-item"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>">1</a></li>
                        <?php if ($start_page > 2): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php for($i = $start_page; $i <= $end_page; $i++): ?>
                    <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                    </li>
                    <?php endfor; ?>
                    
                    <?php if ($end_page < $total_pages): ?>
                        <?php if ($end_page < $total_pages - 1): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>"><?= $total_pages ?></a>
                        </li>
                    <?php endif; ?>
                    
                    <?php if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                            Next <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>
            
            <?php else: ?>
            <div class="alert alert-info text-center py-5">
                <i class="bi bi-emoji-frown display-1"></i>
                <h5 class="mt-3">No products found</h5>
                <p>Try adjusting your filters or search terms.</p>
                <a href="shop.php" class="btn btn-primary mt-2">
                    <i class="bi bi-arrow-repeat"></i> View All Products
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Footer -->
<footer class="bg-dark text-white-50 mt-5 py-4">
    <div class="container text-center">
        <small>&copy; 2025 HelmetShop. All rights reserved. Ride Safe!</small>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>