<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth.php";
require_admin();

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) {
    header("Location: /ecommerce/admin/orders.php");
    exit;
}

// Fetch order information.
// 'o.user_id' and 'o.signature' are included for integrity verification.
$stmt = $pdo->prepare("
    SELECT o.id, o.user_id, o.total, u.full_name, u.email, o.created_at, o.signature
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ?
");
$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    die("Order not found");
}

// ── DIGITAL SIGNATURE VERIFICATION (admin view) ───────────────
// Admin panel shows a clear status so staff can immediately see
// if a financial record has been altered in the database.
$signatureValid = null;
if (!empty($order['signature'])) {
    $signatureValid = order_verify(
        (string)$order['signature'],
        (int)$order['id'],
        (int)$order['user_id'],
        (float)$order['total'],
        (string)$order['created_at']
    );
}
// ── End verification ─────────────────────────────────────────

// Fetch products inside this order.
$stmtItems = $pdo->prepare("
    SELECT oi.quantity, oi.price, p.name 
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
");
$stmtItems->execute([$orderId]);
$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . "/includes/header.php";
?>

<?php if ($signatureValid === false): ?>
    <div class="card" style="background:#fef2f2;border:1px solid #dc2626;margin-bottom:1rem;">
        <div class="cardBody">
            <p style="font-weight:600;color:#dc2626;margin:0 0 .25rem;">
                ⚠️ Warning: Order integrity compromised
            </p>
            <p style="color:#dc2626;margin:0;font-size:.875rem;">
                The HMAC-SHA256 signature does not match this order's stored data.
                The record may have been edited directly in the database after placement.
            </p>
        </div>
    </div>
<?php elseif ($signatureValid === true): ?>
    <div class="card" style="background:#f0fdf4;border:1px solid #16a34a;margin-bottom:1rem;">
        <div class="cardBody" style="padding:.5rem 1rem;">
            <p style="color:#16a34a;margin:0;font-size:.8rem;">
                ✓ Order integrity verified — HMAC-SHA256 signature valid
            </p>
        </div>
    </div>
<?php endif; ?>

<div class="action-bar">
    <div class="page-title">
        <h2>Order #<?= $order['id'] ?></h2>
        <p class="text-muted">Placed by <?= htmlspecialchars($order['full_name']) ?></p>
    </div>
    <a href="/ecommerce/admin/orders.php" class="btn">← Back to Orders</a>
</div>

<div class="grid grid-2-1 gap-lg">

    <!-- Items List -->
    <div class="card table-card">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Vehicle</th>
                    <th class="text-right">Price</th>
                    <th class="text-center">Qty</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td class="admin-name"><?= htmlspecialchars($item['name']) ?></td>
                    <td class="text-right">€<?= number_format((float)$item['price'], 2) ?></td>
                    <td class="text-center">
                        <span class="badge badge-compact"><?= (int)$item['quantity'] ?></span>
                    </td>
                    <td class="text-right text-main">
                        €<?= number_format((float)$item['price'] * (int)$item['quantity'], 2) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Order Summary -->
    <div>
        <div class="card">
            <div class="cardBody">
                <h3 class="cardTitle">Customer Info</h3>
                <div class="mb-md">
                    <div class="summary-label">Name</div>
                    <div class="admin-name"><?= htmlspecialchars($order['full_name']) ?></div>
                </div>
                <div class="mb-md">
                    <div class="summary-label">Email</div>
                    <div><?= htmlspecialchars($order['email']) ?></div>
                </div>
                <div class="mb-md">
                    <div class="summary-label">Order Date</div>
                    <div><?= $order['created_at'] ? htmlspecialchars(date('M j, Y H:i', strtotime((string)$order['created_at']))) : '-' ?></div>
                </div>

                <hr class="divider">

                <h3 class="cardTitle">Payment Info</h3>
                <div class="summary-total-bar">
                    <span class="text-muted">Total Paid</span>
                    <span class="summary-total-value">€<?= number_format((float)$order['total'], 2) ?></span>
                </div>
                
                <div class="delivery-note">
                    Paid ✅
                </div>
            </div>
        </div>
    </div>

</div>

<?php
include __DIR__ . "/includes/footer.php";
?>
