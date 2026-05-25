<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['name'];
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
    $price = floatval($_POST['price']);
    $category_id = intval($_POST['category_id']);
    $brand_id = intval($_POST['brand_id']);
    $stock_quantity = intval($_POST['stock_quantity']);
    $description = $_POST['description'];
    $featured = isset($_POST['featured']) ? 1 : 0;
    
    // Handle image upload
    $targetDir = "images/";
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0777, true);
    }
    
    $fileName = time() . "_" . basename($_FILES["image"]["name"]);
    $targetFile = $targetDir . $fileName;
    $dbPath = "images/" . $fileName;
    
    if (move_uploaded_file($_FILES["image"]["tmp_name"], $targetFile)) {
        $stmt = $conn->prepare("
            INSERT INTO products (name, slug, price, category_id, brand_id, stock_quantity, description, image, featured)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("ssdiiisss", $name, $slug, $price, $category_id, $brand_id, $stock_quantity, $description, $dbPath, $featured);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = "Product added successfully";
        } else {
            $_SESSION['error'] = "Failed to add product";
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = "Failed to upload image";
    }
}

header("Location: admin_dashboard.php#products");
exit();
?>