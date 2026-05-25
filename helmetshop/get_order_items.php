<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'customer') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;

if ($order_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid order ID']);
    exit();
}

// Verify order belongs to user
$verify = $conn->prepare("SELECT order_id, order_number, created_at, total, payment_method, order_status, subtotal, shipping_fee FROM orders WHERE order_id = ? AND customer_id = ?");
$verify->bind_param("ii", $order_id, $_SESSION['user_id']);
$verify->execute();
$order_info = $verify->get_result()->fetch_assoc();

if (!$order_info) {
    echo json_encode(['success' => false, 'message' => 'Order not found']);
    exit();
}
$verify->close();

// Get order items with correct subtotal calculation
$stmt = $conn->prepare("
    SELECT oi.order_item_id, oi.product_name, oi.price, oi.quantity, oi.subtotal, p.image
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.product_id
    WHERE oi.order_id = ?
");
$stmt->bind_param("i", $order_id);
$stmt->execute();
$items_result = $stmt->get_result();
$items = [];

while ($row = $items_result->fetch_assoc()) {
    // Calculate subtotal if not stored
    if (empty($row['subtotal']) || $row['subtotal'] == 0) {
        $row['subtotal'] = floatval($row['price']) * intval($row['quantity']);
    }
    
    $items[] = [
        'product_name' => $row['product_name'],
        'price' => floatval($row['price']),
        'quantity' => intval($row['quantity']),
        'subtotal' => floatval($row['subtotal']),
        'image' => $row['image']
    ];
}
$stmt->close();

// Calculate totals from items
$calculated_subtotal = 0;
foreach ($items as $item) {
    $calculated_subtotal += $item['subtotal'];
}

// Use order total or calculate from items + shipping
$shipping_fee = floatval($order_info['shipping_fee'] ?? 50);
$total = floatval($order_info['total'] ?? ($calculated_subtotal + $shipping_fee));

echo json_encode([
    'success' => true, 
    'items' => $items,
    'order_info' => [
        'order_number' => $order_info['order_number'],
        'created_at' => $order_info['created_at'],
        'payment_method' => $order_info['payment_method'],
        'order_status' => $order_info['order_status'],
        'subtotal' => $calculated_subtotal,
        'shipping_fee' => $shipping_fee,
        'total' => $total
    ]
]);
?>