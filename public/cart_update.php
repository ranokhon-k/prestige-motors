<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth.php";

require_login();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: /ecommerce/public/cart.php");
    exit;
}

$userId = (int)$_SESSION["user"]["id"];
$productId = (int)($_POST["product_id"] ?? 0);
$action = (string)($_POST["action"] ?? "");

if ($productId <= 0 || !in_array($action, ["increase", "decrease", "remove"], true)) {
    $_SESSION["cart_error"] = "Invalid cart action.";
    header("Location: /ecommerce/public/cart.php");
    exit;
}

try {
    $pdo->beginTransaction();

    // Read the cart row and product together so we can validate stock safely.
    $stmt = $pdo->prepare("
        SELECT ci.quantity, p.name, p.stock
        FROM cart_items ci
        JOIN products p ON ci.product_id = p.id
        WHERE ci.user_id = ? AND ci.product_id = ?
        FOR UPDATE
    ");
    $stmt->execute([$userId, $productId]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        $pdo->rollBack();
        $_SESSION["cart_error"] = "Item not found in your cart.";
        header("Location: /ecommerce/public/cart.php");
        exit;
    }

    $quantity = (int)$item["quantity"];
    $stock = (int)$item["stock"];
    $name = (string)$item["name"];

    if ($action === "remove") {
        $deleteStmt = $pdo->prepare("DELETE FROM cart_items WHERE user_id = ? AND product_id = ?");
        $deleteStmt->execute([$userId, $productId]);
        $_SESSION["cart_message"] = "{$name} removed from cart.";
    } elseif ($action === "increase") {
        if ($stock <= 0) {
            $_SESSION["cart_error"] = "{$name} is out of stock.";
        } elseif ($quantity >= $stock) {
            $_SESSION["cart_error"] = "Stock too low 📦 Only {$stock} {$name} available.";
        } else {
            $updateStmt = $pdo->prepare("UPDATE cart_items SET quantity = quantity + 1 WHERE user_id = ? AND product_id = ?");
            $updateStmt->execute([$userId, $productId]);
            $_SESSION["cart_message"] = "{$name} quantity updated.";
        }
    } elseif ($quantity <= 1) {
        $deleteStmt = $pdo->prepare("DELETE FROM cart_items WHERE user_id = ? AND product_id = ?");
        $deleteStmt->execute([$userId, $productId]);
        $_SESSION["cart_message"] = "{$name} removed from cart.";
    } else {
        $updateStmt = $pdo->prepare("UPDATE cart_items SET quantity = quantity - 1 WHERE user_id = ? AND product_id = ?");
        $updateStmt->execute([$userId, $productId]);
        $_SESSION["cart_message"] = "{$name} quantity updated.";
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Cart update error: " . $e->getMessage());
    $_SESSION["cart_error"] = "Could not update your cart. Please try again.";
}

header("Location: /ecommerce/public/cart.php");
exit;
