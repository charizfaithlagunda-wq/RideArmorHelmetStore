<?php
header('Content-Type: application/json');
session_start();
require_once '../db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

$order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;

if (!$order_id) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid order']);
    exit();
}

// Check order payment status
$stmt = $conn->prepare("SELECT payment_status, order_status FROM orders WHERE order_id = ? AND customer_id = ?");
$stmt->bind_param("ii", $order_id, $_SESSION['user_id']);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if ($order) {
    echo json_encode([
        'status' => $order['payment_status'],
        'order_status' => $order['order_status']
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Order not found']);
}
?>