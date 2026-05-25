<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = intval($_POST['product_id']);
    $name = $_POST['name'];
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
    $price = floatval($_POST['price']);
    $category_id = intval($_POST['category_id']);
    $brand_id = intval($_POST['brand_id']);
    $stock_quantity = intval($_POST['stock_quantity']);
    $description = $_POST['description'];
    $featured = isset($_POST['featured']) ? 1 : 0;
    
    // Check if new image uploaded
    if (!empty($_FILES['image']['name'])) {
        $targetDir = "images/";
        $fileName = time() . "_" . basename($_FILES["image"]["name"]);
        $targetFile = $targetDir . $fileName;
        $dbPath = "images/" . $fileName;
        
        if (move_uploaded_file($_FILES["image"]["tmp_name"], $targetFile)) {
            $stmt = $conn->prepare("
                UPDATE products 
                SET name = ?, slug = ?, price = ?, category_id = ?, brand_id = ?, 
                    stock_quantity = ?, description = ?, image = ?, featured = ?
                WHERE product_id = ?
            ");
            $stmt->bind_param("ssdiiisssi", $name, $slug, $price, $category_id, $brand_id, $stock_quantity, $description, $dbPath, $featured, $product_id);
        } else {
            $_SESSION['error'] = "Failed to upload image";
            header("Location: admin_dashboard.php#products");
            exit();
        }
    } else {
        $stmt = $conn->prepare("
            UPDATE products 
            SET name = ?, slug = ?, price = ?, category_id = ?, brand_id = ?, 
                stock_quantity = ?, description = ?, featured = ?
            WHERE product_id = ?
        ");
        $stmt->bind_param("ssdiiisii", $name, $slug, $price, $category_id, $brand_id, $stock_quantity, $description, $featured, $product_id);
    }
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Product updated successfully";
    } else {
        $_SESSION['error'] = "Failed to update product";
    }
    $stmt->close();
}

header("Location: admin_dashboard.php#products");
exit();
?>