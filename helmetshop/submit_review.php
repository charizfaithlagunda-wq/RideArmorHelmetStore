<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'customer') {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = intval($_POST['product_id']);
    $user_id = $_SESSION['user_id'];
    $rating = intval($_POST['rating']);
    $comment = $_POST['comment'];
    
    // Check if user has purchased this product
    $check = $conn->prepare("
        SELECT order_item_id FROM order_items oi
        JOIN orders o ON oi.order_id = o.order_id
        WHERE oi.product_id = ? AND o.customer_id = ? AND o.order_status = 'delivered'
    ");
    $check->bind_param("ii", $product_id, $user_id);
    $check->execute();
    
    if ($check->get_result()->num_rows == 0) {
        $_SESSION['error'] = "You can only review products you have purchased and received.";
        header("Location: product.php?id=" . $product_id);
        exit();
    }
    
    // Insert review
    $stmt = $conn->prepare("
        INSERT INTO reviews (product_id, user_id, rating, comment) 
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE rating = ?, comment = ?
    ");
    $stmt->bind_param("iiissi", $product_id, $user_id, $rating, $comment, $rating, $comment);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Thank you for your review!";
    } else {
        $_SESSION['error'] = "Failed to submit review";
    }
    
    header("Location: product.php?id=" . $product_id);
    exit();
}
?>