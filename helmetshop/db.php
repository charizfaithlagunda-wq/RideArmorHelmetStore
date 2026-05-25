<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'helmet_shop');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die(json_encode(['error' => 'Connection failed: ' . $conn->connect_error]));
}

// Set charset
$conn->set_charset("utf8mb4");

// API Response helper function
function api_response($success, $data = null, $message = '') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message
    ]);
    exit;
}

// Generate unique order number
function generate_order_number() {
    return 'ORD-' . date('Ymd') . '-' . strtoupper(uniqid());
}

// Get product by ID with full details
function get_product_details($product_id) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT p.*, c.name as category_name, b.name as brand_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.category_id
        LEFT JOIN brands b ON p.brand_id = b.brand_id
        WHERE p.product_id = ?
    ");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($product) {
        // Get additional images
        $stmt = $conn->prepare("SELECT image_url FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $product['images'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        // Get attributes
        $stmt = $conn->prepare("SELECT attribute_name, attribute_value FROM product_attributes WHERE product_id = ?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $product['attributes'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    
    return $product;
}

// Get user cart count
function get_cart_count($user_id) {
    global $conn;
    $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) as count FROM cart_items WHERE customer_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result['count'] ?? 0;
}

// Add notification
function add_notification($user_id, $title, $message) {
    global $conn;
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $user_id, $title, $message);
    $stmt->execute();
    $stmt->close();
}
?>