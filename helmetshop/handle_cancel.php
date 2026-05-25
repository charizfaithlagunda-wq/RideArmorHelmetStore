<?php
session_start();
require_once 'db.php';

// Security check
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$action = isset($_GET['action']) ? $_GET['action'] : '';

if ($id <= 0) {
    $_SESSION['error'] = "Invalid request ID";
    header("Location: admin_dashboard.php#cancellations");
    exit();
}

// Get request details
$stmt = $conn->prepare("SELECT * FROM cancel_requests WHERE cancel_id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$request) {
    $_SESSION['error'] = "Cancel request not found";
    header("Location: admin_dashboard.php#cancellations");
    exit();
}

if ($action === 'approve') {
    $conn->begin_transaction();
    
    try {
        // Update cancel request
        $stmt = $conn->prepare("UPDATE cancel_requests SET status = 'approved', processed_at = NOW() WHERE cancel_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
        
        // Update order status
        $stmt = $conn->prepare("UPDATE orders SET order_status = 'cancelled', updated_at = NOW() WHERE order_id = ?");
        $stmt->bind_param("i", $request['order_id']);
        $stmt->execute();
        $stmt->close();
        
        // Add notification
        $message = "Your cancel request for order has been APPROVED. Your order has been cancelled.";
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'Cancel Request Approved', ?)");
        $stmt->bind_param("is", $request['customer_id'], $message);
        $stmt->execute();
        $stmt->close();
        
        $conn->commit();
        $_SESSION['success'] = "Cancel request approved. Order has been cancelled.";
        
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Failed to approve request: " . $e->getMessage();
    }
    
} elseif ($action === 'reject') {
    // Update cancel request
    $stmt = $conn->prepare("UPDATE cancel_requests SET status = 'rejected', processed_at = NOW() WHERE cancel_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    
    // Add notification
    $message = "Your cancel request for order has been REJECTED. Your order will continue processing.";
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'Cancel Request Rejected', ?)");
    $stmt->bind_param("is", $request['customer_id'], $message);
    $stmt->execute();
    $stmt->close();
    
    $_SESSION['success'] = "Cancel request rejected.";
    
} else {
    $_SESSION['error'] = "Invalid action";
}

header("Location: admin_dashboard.php#cancellations");
exit();
?>