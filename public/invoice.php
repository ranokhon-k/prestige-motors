<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth.php";

require_login();

$orderId = (int)($_GET["id"] ?? 0);
if ($orderId <= 0) {
    header("Location: /ecommerce/public/orders.php");
    exit;
}

$user = current_user();
$userId = (int)($user["id"] ?? 0);

// Get the order and customer name for the invoice.
// 'signature' and 'user_id' are fetched for integrity verification.
$stmt = $pdo->prepare("
    SELECT o.id, o.user_id, o.total, o.created_at, o.signature, u.full_name
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ? AND o.user_id = ?
");
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    die("Invoice not found");
}

// ── DIGITAL SIGNATURE VERIFICATION ───────────────────────────
// Invoices reflect financial commitments; verifying the signature
// here ensures the invoice total has not been modified in the DB
// since the order was placed.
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

// Get all purchased products shown on the invoice.
$stmtItems = $pdo->prepare("
    SELECT oi.quantity, oi.price, p.name
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
    ORDER BY oi.id ASC
");
$stmtItems->execute([$orderId]);
$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . "/../includes/header.php";
?>

<?php if ($signatureValid === false): ?>
    <div class="card alert alert-danger">
        <div class="cardBody">
            <p class="alert-title text-danger">⚠️ Warning: Order integrity compromised</p>
            <p class="alert-text text-danger">
                The digital signature for this invoice does not match the stored data.
                This order may have been tampered with. Please contact support immediately.
            </p>
        </div>
    </div>
<?php elseif ($signatureValid === true): ?>
    <div class="card" style="background:var(--color-success-bg,#f0fdf4);border-color:var(--color-success,#16a34a);">
        <div class="cardBody" style="padding:0.6rem 1rem;">
            <p class="m-0 text-xs" style="color:var(--color-success,#16a34a);">
                ✓ Invoice integrity verified — digital signature valid
            </p>
        </div>
    </div>
<?php endif; ?>

<div class="sectionHeader">
    <div>
        <h2 class="sectionTitle"><?= t("invoice") ?> #<?= (int)$order["id"] ?></h2>
        <p class="sectionSub"><?= t("thank_purchase") ?> 🧾</p>
    </div>
    <button class="btn btnPrimary" onclick="window.print()"><?= t("print_invoice") ?></button>
</div>

<div class="grid grid-2-1 gap-lg">
    <div class="card table-card">
        <table class="table">
            <thead>
                <tr>
                    <th><?= t("product") ?></th>
                    <th class="text-center"><?= t("quantity") ?></th>
                    <th class="text-right"><?= t("price") ?></th>
                    <th class="text-right"><?= t("total") ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $lineTotal = (float)$item["price"] * (int)$item["quantity"]; ?>
                    <tr>
                        <td class="table-product-name"><?= htmlspecialchars((string)$item["name"]) ?></td>
                        <td class="text-center">
                            <span class="badge badge-compact"><?= (int)$item["quantity"] ?></span>
                        </td>
                        <td class="text-right">€<?= number_format((float)$item["price"], 2) ?></td>
                        <td class="text-right table-money">€<?= number_format($lineTotal, 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div>
        <div class="card">
            <div class="cardBody">
                <h3 class="cardTitle"><?= t("invoice_details") ?></h3>
                <div class="mb-md">
                    <div class="summary-label"><?= t("customer") ?></div>
                    <div class="summary-value"><?= htmlspecialchars((string)$order["full_name"]) ?></div>
                </div>
                <div class="mb-md">
                    <div class="summary-label"><?= t("order_id") ?></div>
                    <div>#<?= (int)$order["id"] ?></div>
                </div>
                <div class="mb-md">
                    <div class="summary-label"><?= t("date") ?></div>
                    <div><?= $order["created_at"] ? htmlspecialchars(date("M j, Y H:i", strtotime((string)$order["created_at"]))) : "-" ?></div>
                </div>
                <hr class="divider">
                <div class="summary-total-bar">
                    <span class="text-muted"><?= t("total_amount") ?></span>
                    <span class="summary-total-value">€<?= number_format((float)$order["total"], 2) ?></span>
                </div>
                <div class="delivery-note">
                    <?= t("delivery") ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
include __DIR__ . "/../includes/footer.php";
?>
