<?php
session_start();
require_once 'db.php';

// Get cart count
$cartCount = isset($_SESSION['user_id']) ? get_cart_count($_SESSION['user_id']) : 0;

// Get featured products
$featured = $conn->query("
    SELECT p.*, c.name as category_name, b.name as brand_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.category_id
    LEFT JOIN brands b ON p.brand_id = b.brand_id
    WHERE p.featured = 1
    ORDER BY p.created_at DESC
    LIMIT 8
");

// Get new arrivals
$newArrivals = $conn->query("
    SELECT p.*, c.name as category_name, b.name as brand_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.category_id
    LEFT JOIN brands b ON p.brand_id = b.brand_id
    ORDER BY p.created_at DESC
    LIMIT 8
");

// Get categories for navigation
$categories = $conn->query("SELECT * FROM categories ORDER BY name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HelmetShop - Premium Motorcycle Helmets</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .hero-section {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            color: white;
            padding: 80px 0;
        }
        .product-card {
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        .badge-new {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #ff6b6b;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: bold;
        }
        .footer {
            background: #1a1a2e;
            color: #fff;
            padding: 50px 0 20px;
        }
        .navbar-brand img {
            height: 40px;
        }
        .category-card {
            background: #f8f9fa;
            padding: 20px;
            text-align: center;
            border-radius: 10px;
            transition: all 0.3s;
        }
        .category-card:hover {
            background: #e9ecef;
            transform: scale(1.05);
        }
        .rating-stars {
            color: #ffc107;
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <img src="images/helmet-logo.png" alt="HelmetShop" onerror="this.src='https://via.placeholder.com/40'">
            <span class="ms-2 fw-bold fs-4">HelmetShop</span>
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarContent">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarContent">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link active" href="index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="shop.php">Shop</a></li>
                <li class="nav-item"><a class="nav-link" href="track.php">Track Order</a></li>
                <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                <li class="nav-item"><a class="nav-link" href="admin_dashboard.php">Admin Panel</a></li>
                <?php endif; ?>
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

<!-- Hero Section -->
<section class="hero-section">
    <div class="container text-center">
        <h1 class="display-4 fw-bold mb-3">Premium Motorcycle Helmets</h1>
        <p class="lead mb-4">Safety meets style. Shop the best helmets from top brands.</p>
        <a href="shop.php" class="btn btn-primary btn-lg">Shop Now</a>
    </div>
</section>

<!-- Categories Section -->
<section class="container my-5">
    <h2 class="text-center mb-4">Shop by Category</h2>
    <div class="row g-4">
        <?php while ($cat = $categories->fetch_assoc()): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="shop.php?category=<?= $cat['category_id'] ?>" class="text-decoration-none">
                <div class="category-card">
                    <i class="bi bi-shield-check display-4"></i>
                    <h6 class="mt-2 mb-0"><?= htmlspecialchars($cat['name']) ?></h6>
                </div>
            </a>
        </div>
        <?php endwhile; ?>
    </div>
</section>

<!-- Featured Products -->
<section class="container my-5">
    <h2 class="text-center mb-4">✨ Featured Helmets</h2>
    <div class="row g-4">
        <?php if ($featured && $featured->num_rows > 0): ?>
            <?php while ($product = $featured->fetch_assoc()): ?>
            <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                <div class="card product-card h-100 border-0 shadow">
                    <div class="position-relative">
                        <img src="<?= htmlspecialchars($product['image']) ?>" class="card-img-top" alt="<?= htmlspecialchars($product['name']) ?>" style="height: 200px; object-fit: cover;">
                        <span class="badge-new">Featured</span>
                    </div>
                    <div class="card-body">
                        <small class="text-muted"><?= htmlspecialchars($product['brand_name'] ?? '') ?></small>
                        <h5 class="card-title mt-1"><?= htmlspecialchars($product['name']) ?></h5>
                        <p class="card-text text-primary fw-bold fs-5">₱<?= number_format($product['price'], 2) ?></p>
                        <div class="rating-stars mb-2">
                            <i class="bi bi-star-fill"></i>
                            <i class="bi bi-star-fill"></i>
                            <i class="bi bi-star-fill"></i>
                            <i class="bi bi-star-fill"></i>
                            <i class="bi bi-star-half"></i>
                        </div>
                        <a href="product.php?id=<?= $product['product_id'] ?>" class="btn btn-outline-primary w-100">View Details</a>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        <?php endif; ?>
    </div>
</section>

<!-- New Arrivals -->
<section class="container my-5">
    <h2 class="text-center mb-4">🔥 New Arrivals</h2>
    <div class="row g-4">
        <?php if ($newArrivals && $newArrivals->num_rows > 0): ?>
            <?php while ($product = $newArrivals->fetch_assoc()): ?>
            <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                <div class="card product-card h-100 border-0 shadow">
                    <img src="<?= htmlspecialchars($product['image']) ?>" class="card-img-top" alt="<?= htmlspecialchars($product['name']) ?>" style="height: 200px; object-fit: cover;">
                    <div class="card-body">
                        <small class="text-muted"><?= htmlspecialchars($product['brand_name'] ?? '') ?></small>
                        <h5 class="card-title mt-1"><?= htmlspecialchars($product['name']) ?></h5>
                        <p class="card-text text-primary fw-bold fs-5">₱<?= number_format($product['price'], 2) ?></p>
                        <a href="product.php?id=<?= $product['product_id'] ?>" class="btn btn-outline-primary w-100">View Details</a>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        <?php endif; ?>
    </div>
    <div class="text-center mt-4">
        <a href="shop.php" class="btn btn-primary btn-lg">View All Products</a>
    </div>
</section>

<!-- Features -->
<section class="bg-light py-5">
    <div class="container">
        <div class="row text-center">
            <div class="col-md-3 mb-4">
                <i class="bi bi-truck display-4 text-primary"></i>
                <h5 class="mt-2">Free Shipping</h5>
                <p class="text-muted">On orders over ₱3000</p>
            </div>
            <div class="col-md-3 mb-4">
                <i class="bi bi-shield-check display-4 text-primary"></i>
                <h5 class="mt-2">Safety Certified</h5>
                <p class="text-muted">DOT & ECE approved</p>
            </div>
            <div class="col-md-3 mb-4">
                <i class="bi bi-arrow-repeat display-4 text-primary"></i>
                <h5 class="mt-2">30-Day Returns</h5>
                <p class="text-muted">Easy return policy</p>
            </div>
            <div class="col-md-3 mb-4">
                <i class="bi bi-headset display-4 text-primary"></i>
                <h5 class="mt-2">24/7 Support</h5>
                <p class="text-muted">Customer service</p>
            </div>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="footer">
    <div class="container">
        <div class="row">
            <div class="col-md-4 mb-4">
                <h5 class="text-primary">HelmetShop</h5>
                <p>Your trusted source for premium motorcycle helmets. Safety first, always.</p>
                <div>
                    <a href="#" class="text-white me-3"><i class="bi bi-facebook"></i></a>
                    <a href="#" class="text-white me-3"><i class="bi bi-instagram"></i></a>
                    <a href="#" class="text-white me-3"><i class="bi bi-twitter"></i></a>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <h6>Quick Links</h6>
                <ul class="list-unstyled">
                    <li><a href="index.php" class="text-white-50 text-decoration-none">Home</a></li>
                    <li><a href="shop.php" class="text-white-50 text-decoration-none">Shop</a></li>
                    <li><a href="track.php" class="text-white-50 text-decoration-none">Track Order</a></li>
                    <li><a href="contact.php" class="text-white-50 text-decoration-none">Contact Us</a></li>
                </ul>
            </div>
            <div class="col-md-4 mb-4">
                <h6>Contact Info</h6>
                <p class="text-white-50 mb-1"><i class="bi bi-envelope"></i> support@helmetshop.com</p>
                <p class="text-white-50 mb-1"><i class="bi bi-phone"></i> +1 (555) 123-4567</p>
                <p class="text-white-50"><i class="bi bi-geo-alt"></i> 123 Helmet St, Metro Manila</p>
            </div>
        </div>
        <hr class="border-secondary">
        <div class="text-center text-white-50 small">
            &copy; 2025 HelmetShop. All rights reserved.
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>