<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth.php";

require_login();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: /ecommerce/public/index.php");
  exit;
}

$productId = (int)($_POST["product_id"] ?? 0);
if ($productId <= 0) {
  header("Location: /ecommerce/public/index.php");
  exit;
}

$userId = (int)$_SESSION["user"]["id"];

try {
  $pdo->beginTransaction();

  // Lock the product while we check stock and update this user's cart.
  $stmt = $pdo->prepare("SELECT id, name, stock FROM products WHERE id = ? FOR UPDATE");
  $stmt->execute([$productId]);
  $product = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$product) {
    $pdo->rollBack();
    $_SESSION["cart_error"] = "Oops 😅 Product not found";
    header("Location: /ecommerce/public/index.php");
    exit;
  }

  $stock = (int)$product["stock"];
  $productName = (string)$product["name"];

  $cartStmt = $pdo->prepare("SELECT quantity FROM cart_items WHERE user_id = ? AND product_id = ?");
  $cartStmt->execute([$userId, $productId]);
  $cartRow = $cartStmt->fetch(PDO::FETCH_ASSOC);
  $inCartQty = $cartRow ? (int)$cartRow["quantity"] : 0;

  if ($stock <= 0) {
    $_SESSION["cart_error"] = "Oops 😅 {$productName} is out of stock 📦";
  } elseif ($inCartQty >= $stock) {
    $_SESSION["cart_error"] = "Stock too low 📦 Only {$stock} {$productName} available.";
  } elseif ($cartRow) {
    $updateStmt = $pdo->prepare("UPDATE cart_items SET quantity = quantity + 1 WHERE user_id = ? AND product_id = ?");
    $updateStmt->execute([$userId, $productId]);
    $_SESSION["cart_message"] = "{$productName} added to cart ✅";
  } else {
    $insertStmt = $pdo->prepare("INSERT INTO cart_items (user_id, product_id, quantity) VALUES (?, ?, 1)");
    $insertStmt->execute([$userId, $productId]);
    $_SESSION["cart_message"] = "{$productName} added to cart ✅";
  }

  $pdo->commit();
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }

  error_log("Cart add error: " . $e->getMessage());
  $_SESSION["cart_error"] = "Could not update your cart. Please try again.";
}

header("Location: /ecommerce/public/cart.php");
exit;
