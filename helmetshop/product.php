<?php
session_start();
require_once 'db.php';

$product_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$product = get_product_details($product_id);

if (!$product) {
    header("Location: shop.php");
    exit();
}

// Handle add to cart (direct form submission)
$message = '';
$message_type = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'customer') {
        $message = "Please login to add items to cart.";
        $message_type = "warning";
    } else {
        $customer_id = $_SESSION['user_id'];
        $cart_product_id = intval($_POST['product_id']);
        $quantity = intval($_POST['quantity']);
        
        // Get product price
        $price_stmt = $conn->prepare("SELECT price FROM products WHERE product_id = ?");
        $price_stmt->bind_param("i", $cart_product_id);
        $price_stmt->execute();
        $price_result = $price_stmt->get_result();
        $product_data = $price_result->fetch_assoc();
        $price = $product_data['price'];
        $price_stmt->close();
        
        // Check if already in cart
        $check_stmt = $conn->prepare("SELECT cart_item_id, quantity FROM cart_items WHERE customer_id = ? AND product_id = ?");
        $check_stmt->bind_param("ii", $customer_id, $cart_product_id);
        $check_stmt->execute();
        $existing = $check_stmt->get_result()->fetch_assoc();
        
        if ($existing) {
            $new_quantity = $existing['quantity'] + $quantity;
            $update_stmt = $conn->prepare("UPDATE cart_items SET quantity = ?, price = ? WHERE cart_item_id = ?");
            $update_stmt->bind_param("idi", $new_quantity, $price, $existing['cart_item_id']);
            if ($update_stmt->execute()) {
                $message = "Cart updated successfully!";
                $message_type = "success";
            }
            $update_stmt->close();
        } else {
            // Insert with price (since cart_items has price column)
            $insert_stmt = $conn->prepare("INSERT INTO cart_items (customer_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
            $insert_stmt->bind_param("iiid", $customer_id, $cart_product_id, $quantity, $price);
            
            if ($insert_stmt->execute()) {
                $message = "Item added to cart successfully!";
                $message_type = "success";
            } else {
                $message = "Failed to add to cart: " . $conn->error;
                $message_type = "danger";
            }
            $insert_stmt->close();
        }
        $check_stmt->close();
    }
}

$cartCount = isset($_SESSION['user_id']) ? get_cart_count($_SESSION['user_id']) : 0;

// Get related products (same category)
$related = $conn->prepare("
    SELECT * FROM products 
    WHERE category_id = ? AND product_id != ? 
    LIMIT 4
");
$related->bind_param("ii", $product['category_id'], $product_id);
$related->execute();
$related_products = $related->get_result();

// Get reviews
$reviews = $conn->prepare("
    SELECT r.*, u.fullname 
    FROM reviews r
    JOIN users u ON r.user_id = u.user_id
    WHERE r.product_id = ? AND r.is_approved = 1
    ORDER BY r.created_at DESC
");
$reviews->bind_param("i", $product_id);
$reviews->execute();
$product_reviews = $reviews->get_result();

// Calculate average rating
$avg_rating = $conn->prepare("SELECT AVG(rating) as avg FROM reviews WHERE product_id = ? AND is_approved = 1");
$avg_rating->bind_param("i", $product_id);
$avg_rating->execute();
$rating_data = $avg_rating->get_result()->fetch_assoc();
$average_rating = round($rating_data['avg'] ?? 0, 1);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($product['name']) ?> - HelmetShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .product-image {
            width: 100%;
            border-radius: 10px;
        }
        .thumbnail {
            width: 80px;
            cursor: pointer;
            border-radius: 5px;
            transition: opacity 0.3s;
        }
        .thumbnail:hover {
            opacity: 0.7;
        }
        .rating-stars {
            color: #ffc107;
        }
        .quantity-input {
            width: 80px;
        }
        .toast-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
        }
    </style>
</head>
<body class="bg-light">

<!-- Toast Notification -->
<div class="toast-notification">
    <?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
        <i class="bi bi-<?= $message_type == 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill' ?> me-2"></i>
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
</div>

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
            </ul>
            <div class="d-flex">
                <?php if (isset($_SESSION['user_id'])): ?>
                <a href="my_orders.php" class="btn btn-outline-light me-2">My Orders</a>
                <a href="cart.php" class="btn btn-outline-light position-relative me-2">
                    <i class="bi bi-cart"></i>
                    <span class="badge bg-danger rounded-pill"><?= $cartCount ?></span>
                </a>
                <div class="dropdown">
                    <button class="btn btn-outline-light dropdown-toggle" data-bs-toggle="dropdown">
                        <i class="bi bi-person"></i> <?= htmlspecialchars($_SESSION['user_name'] ?? 'Account') ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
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
        <!-- Product Images -->
        <div class="col-md-6 mb-4">
            <img src="<?= htmlspecialchars($product['image']) ?>" class="product-image mb-3" id="mainImage" alt="<?= htmlspecialchars($product['name']) ?>">
            <?php if (!empty($product['images'])): ?>
            <div class="d-flex gap-2 flex-wrap">
                <img src="<?= htmlspecialchars($product['image']) ?>" class="thumbnail" onclick="changeImage(this.src)">
                <?php foreach($product['images'] as $img): ?>
                <img src="<?= htmlspecialchars($img['image_url']) ?>" class="thumbnail" onclick="changeImage(this.src)">
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Product Info -->
        <div class="col-md-6">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="shop.php">Shop</a></li>
                    <li class="breadcrumb-item">
                        <a href="shop.php?category=<?= $product['category_id'] ?>"><?= htmlspecialchars($product['category_name']) ?></a>
                    </li>
                    <li class="breadcrumb-item active"><?= htmlspecialchars($product['brand_name']) ?></li>
                </ol>
            </nav>
            
            <h2><?= htmlspecialchars($product['name']) ?></h2>
            
            <div class="rating-stars mb-2">
                <?php for($i = 1; $i <= 5; $i++): ?>
                    <?php if($i <= $average_rating): ?>
                        <i class="bi bi-star-fill"></i>
                    <?php elseif($i - 0.5 <= $average_rating): ?>
                        <i class="bi bi-star-half"></i>
                    <?php else: ?>
                        <i class="bi bi-star"></i>
                    <?php endif; ?>
                <?php endfor; ?>
                <span class="text-muted ms-2">(<?= $product_reviews->num_rows ?> reviews)</span>
            </div>
            
            <h3 class="text-primary mb-3">₱<?= number_format($product['price'], 2) ?></h3>
            
            <div class="mb-3">
                <span class="badge bg-<?= $product['stock_quantity'] > 10 ? 'success' : ($product['stock_quantity'] > 0 ? 'warning' : 'danger') ?>">
                    <?= $product['stock_quantity'] > 0 ? "In Stock ({$product['stock_quantity']})" : 'Out of Stock' ?>
                </span>
            </div>
            
            <p class="mb-4"><?= nl2br(htmlspecialchars($product['description'])) ?></p>
            
            <!-- Product Attributes -->
            <?php if (!empty($product['attributes'])): ?>
            <div class="mb-4">
                <h6>Specifications</h6>
                <table class="table table-sm table-borderless">
                    <?php foreach($product['attributes'] as $attr): ?>
                    <tr>
                        <th width="40%"><?= htmlspecialchars($attr['attribute_name']) ?></th>
                        <td><?= htmlspecialchars($attr['attribute_value']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>
            
            <!-- Add to Cart Form -->
            <?php if ($product['stock_quantity'] > 0): ?>
            <form method="POST" action="" class="d-flex gap-3 mb-4">
                <input type="hidden" name="product_id" value="<?= $product['product_id'] ?>">
                <input type="number" name="quantity" class="form-control quantity-input" value="1" min="1" max="<?= $product['stock_quantity'] ?>">
                <button type="submit" name="add_to_cart" class="btn btn-primary btn-lg flex-grow-1">
                    <i class="bi bi-cart-plus"></i> Add to Cart
                </button>
            </form>
            <?php else: ?>
            <button class="btn btn-secondary btn-lg w-100 mb-4" disabled>
                <i class="bi bi-x-circle"></i> Out of Stock
            </button>
            <?php endif; ?>
            
            <div class="mt-4">
                <div class="d-flex gap-3 text-muted flex-wrap">
                    <div><i class="bi bi-truck"></i> Free Shipping on orders ₱3000+</div>
                    <div><i class="bi bi-arrow-repeat"></i> 30-Day Returns</div>
                    <div><i class="bi bi-shield-check"></i> Safety Certified</div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Reviews Section -->
    <div class="row mt-5">
        <div class="col-12">
            <h4>Customer Reviews</h4>
            <hr>
            
            <?php if (isset($_SESSION['user_id']) && $_SESSION['user_role'] == 'customer'): ?>
            <div class="card mb-4">
                <div class="card-body">
                    <h6>Write a Review</h6>
                    <form action="submit_review.php" method="POST" onsubmit="return confirm('Submit your review?')">
                        <input type="hidden" name="product_id" value="<?= $product_id ?>">
                        <div class="mb-3">
                            <label>Rating</label>
                            <select name="rating" class="form-select" style="width: auto;" required>
                                <option value="5">5 - Excellent</option>
                                <option value="4">4 - Very Good</option>
                                <option value="3">3 - Good</option>
                                <option value="2">2 - Fair</option>
                                <option value="1">1 - Poor</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <textarea name="comment" class="form-control" rows="3" placeholder="Share your experience with this helmet..." required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Submit Review</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($product_reviews->num_rows > 0): ?>
                <?php while($review = $product_reviews->fetch_assoc()): ?>
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <strong><?= htmlspecialchars($review['fullname']) ?></strong>
                            <small class="text-muted"><?= date('M d, Y', strtotime($review['created_at'])) ?></small>
                        </div>
                        <div class="rating-stars my-2">
                            <?php for($i = 1; $i <= 5; $i++): ?>
                                <i class="bi bi-star<?= $i <= $review['rating'] ? '-fill' : '' ?>"></i>
                            <?php endfor; ?>
                        </div>
                        <p class="mb-0"><?= nl2br(htmlspecialchars($review['comment'])) ?></p>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="text-muted">No reviews yet. Be the first to review this product!</p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Related Products -->
    <?php if ($related_products->num_rows > 0): ?>
    <div class="row mt-5">
        <div class="col-12">
            <h4>You May Also Like</h4>
            <div class="row g-4 mt-2">
                <?php while($related_product = $related_products->fetch_assoc()): ?>
                <div class="col-6 col-md-3">
                    <div class="card h-100 border-0 shadow-sm">
                        <img src="<?= htmlspecialchars($related_product['image']) ?>" class="card-img-top" style="height: 150px; object-fit: cover;">
                        <div class="card-body">
                            <h6 class="card-title"><?= htmlspecialchars($related_product['name']) ?></h6>
                            <p class="text-primary fw-bold">₱<?= number_format($related_product['price'], 2) ?></p>
                            <a href="product.php?id=<?= $related_product['product_id'] ?>" class="btn btn-sm btn-outline-primary w-100">View</a>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function changeImage(src) {
    document.getElementById('mainImage').src = src;
}

// Auto-hide PHP alerts after 3 seconds
setTimeout(function() {
    var alerts = document.querySelectorAll('.toast-notification .alert');
    alerts.forEach(function(alert) {
        var bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 3000);
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>