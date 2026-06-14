<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth.php"; // security.php is loaded inside auth.php
require_login();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: /ecommerce/public/cart.php");
    exit;
}

// ── FAKE DATA PREVENTION — user ID ───────────────────────────
// The user ID is ALWAYS taken from the server-side session,
// never from POST/GET.  Any attempt to spoof a different user's
// ID via hidden form fields is silently ignored here.
$userId = (int)$_SESSION["user"]["id"];

// ── FAKE DATA PREVENTION — reject injected price/total fields ─
// Prices and totals must come from the database (via the cart
// JOIN below), not from the client.  If a client submits these
// fields we terminate the request immediately.
if (isset($_POST["price"]) || isset($_POST["total"]) || isset($_POST["amount"])) {
    http_response_code(400);
    die("Rejected: price manipulation attempt detected.");
}

$validPromoCodes = [
    "PRESTIGE5" => 0.05,
];
$promoCode = strtoupper(trim($_POST["promo_code"] ?? ""));
$discountRate = $validPromoCodes[$promoCode] ?? 0.0;

try {
    $pdo->beginTransaction();

    // ── FAKE DATA PREVENTION — server-side price recalculation ──
    // Prices and stock levels are read exclusively from the products
    // table (joined below).  Nothing from the checkout POST form is
    // used to compute the order total.  This makes price-tampering
    // via Burp Suite or browser DevTools completely ineffective.
    // Read this user's database cart and lock rows while the order is created.
    $cartStmt = $pdo->prepare("
        SELECT 
            ci.product_id,
            ci.quantity,
            p.name,
            p.price,
            p.stock
        FROM cart_items ci
        JOIN products p ON ci.product_id = p.id
        WHERE ci.user_id = ?
        FOR UPDATE
    ");
    $cartStmt->execute([$userId]);
    $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$cartItems) {
        $pdo->rollBack();
        header("Location: /ecommerce/public/cart.php");
        exit;
    }

    $insufficientStock = [];
    $total = 0.0;

    foreach ($cartItems as $item) {
        $qty = (int)$item["quantity"];
        $availableStock = (int)$item["stock"];
        if ($availableStock < $qty) {
            $insufficientStock[] = [
                "id" => (int)$item["product_id"],
                "name" => (string)$item["name"],
                "requested" => $qty,
                "available" => $availableStock,
            ];
        }

        $total += (float)$item["price"] * $qty;
    }

    if ($insufficientStock) {
        $pdo->rollBack();

        $error = "Stock too low 📦\n\n";
        foreach ($insufficientStock as $item) {
            $error .= "- {$item['name']}: Only {$item['available']} available (you requested {$item['requested']})\n";
        }

        $_SESSION["checkout_error"] = $error;
        header("Location: /ecommerce/public/checkout.php");
        exit;
    }

    $discountAmount = $discountRate > 0 ? $total * $discountRate : 0.0;
    $finalTotal = $total - $discountAmount;

    // Save the order, then save each product inside the order.
    $orderStmt = $pdo->prepare("INSERT INTO orders (user_id, total, created_at) VALUES (?, ?, NOW())");
    $orderStmt->execute([$userId, $finalTotal]);
    $orderId = (int)$pdo->lastInsertId();

    $insertItemStmt = $pdo->prepare(
        "INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)"
    );
    $updateStockStmt = $pdo->prepare(
        "UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?"
    );
    $deleteCartStmt = $pdo->prepare("DELETE FROM cart_items WHERE user_id = ?");

    foreach ($cartItems as $item) {
        $pid = (int)$item["product_id"];
        $qty = (int)$item["quantity"];
        $price = (float)$item["price"];

        $insertItemStmt->execute([$orderId, $pid, $qty, $price]);

        $updateStockStmt->execute([$qty, $pid, $qty]);
        if ($updateStockStmt->rowCount() === 0) {
            throw new Exception("Stock too low 📦 for product ID {$pid}.");
        }
    }

    // ── DIGITAL SIGNATURE ────────────────────────────────────────
    // Read back the exact created_at value MySQL assigned so the
    // signature is reproducible on every future verification.
    $tsStmt = $pdo->prepare("SELECT created_at FROM orders WHERE id = ?");
    $tsStmt->execute([$orderId]);
    $orderCreatedAt = (string)$tsStmt->fetchColumn();

    // Sign: order_id | user_id | total | created_at  (HMAC-SHA256)
    $orderSignature = order_sign($orderId, $userId, $finalTotal, $orderCreatedAt);
    // ── End digital signature ────────────────────────────────────

    // ── AES-256-CBC ENCRYPTION — shipping address ─────────────
    // Personally-identifiable shipping details are encrypted
    // before being stored; only the server (holding ENCRYPT_KEY)
    // can decrypt them.
    $shippingPlaintext = implode(', ', array_filter(array_map('trim', [
        $_POST["first_name"] ?? '',
        $_POST["last_name"]  ?? '',
        $_POST["address"]    ?? '',
        $_POST["city"]       ?? '',
        $_POST["zip"]        ?? '',
        $_POST["country"]    ?? '',
    ])));
    $enc = encryptData($shippingPlaintext);
    // ── End encryption ────────────────────────────────────────

    // Persist the signature and encrypted shipping on the order row.
    $secStmt = $pdo->prepare(
        "UPDATE orders
            SET signature                  = ?,
                shipping_address_encrypted = ?,
                shipping_iv                = ?
          WHERE id = ?"
    );
    $secStmt->execute([$orderSignature, $enc['data'], $enc['iv'], $orderId]);

    // The order was created, so remove the purchased products from the cart.
    $deleteCartStmt->execute([$userId]);

    $pdo->commit();

    unset($_SESSION["checkout_error"]);

    header("Location: /ecommerce/public/order_success.php?id=" . $orderId);
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Order placement error: " . $e->getMessage());

    $_SESSION["checkout_error"] = "Order failed: " . $e->getMessage();
    header("Location: /ecommerce/public/checkout.php");
    exit;
}
