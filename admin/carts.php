<?php
declare(strict_types=1);

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth.php";
require_admin();

// Group cart rows by user so admins can spot active or abandoned carts.
$summaryStmt = $pdo->query("
    SELECT 
        u.id AS user_id,
        u.full_name,
        u.email,
        COUNT(ci.id) AS product_count,
        SUM(ci.quantity) AS item_count,
        SUM(ci.quantity * p.price) AS cart_total,
        MIN(ci.created_at) AS first_added
    FROM cart_items ci
    JOIN users u ON ci.user_id = u.id
    JOIN products p ON ci.product_id = p.id
    GROUP BY u.id, u.full_name, u.email
    ORDER BY first_added ASC
");
$carts = $summaryStmt->fetchAll(PDO::FETCH_ASSOC);

// Show the products inside each cart.
$itemStmt = $pdo->query("
    SELECT 
        ci.user_id,
        ci.quantity,
        ci.created_at,
        p.name,
        p.price,
        p.stock
    FROM cart_items ci
    JOIN products p ON ci.product_id = p.id
    ORDER BY ci.user_id ASC, ci.created_at ASC
");
$cartProducts = [];
foreach ($itemStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $cartProducts[(int)$row["user_id"]][] = $row;
}

include __DIR__ . "/includes/header.php";
?>

<div class="action-bar">
    <div class="page-title">
        <h2>Active Carts</h2>
        <p class="text-muted">See customers interested in vehicles</p>
    </div>
</div>

<div class="admin-table-container">
  <?php if (!$carts): ?>
    <div class="admin-empty">
        <p class="text-muted">No active carts found.</p>
    </div>
  <?php else: ?>
    <table class="admin-table">
        <thead>
        <tr>
            <th>Customer</th>
            <th>Vehicles</th>
            <th class="text-center">Items</th>
            <th class="text-right">Cart Total</th>
            <th class="text-center">Status</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($carts as $cart): ?>
            <?php
                $userId = (int)$cart["user_id"];
                $firstAdded = (string)$cart["first_added"];
                $isAbandoned = $firstAdded !== "" && strtotime($firstAdded) < strtotime("-1 day");
            ?>
            <tr>
                <td>
                    <div class="admin-name"><?= htmlspecialchars((string)$cart["full_name"]) ?></div>
                    <div class="text-muted text-xs"><?= htmlspecialchars((string)$cart["email"]) ?></div>
                </td>
                <td>
                    <?php foreach ($cartProducts[$userId] ?? [] as $product): ?>
                        <div class="mb-xs">
                            <?= (int)$product["quantity"] ?>x
                            <strong><?= htmlspecialchars((string)$product["name"]) ?></strong>
                            <span class="text-muted">
                                (€<?= number_format((float)$product["price"], 2) ?>, stock <?= (int)$product["stock"] ?>)
                            </span>
                        </div>
                    <?php endforeach; ?>
                </td>
                <td class="text-center"><?= (int)$cart["item_count"] ?></td>
                <td class="text-right">€<?= number_format((float)$cart["cart_total"], 2) ?></td>
                <td class="text-center">
                    <?php if ($isAbandoned): ?>
                        <span class="badge text-stock-warning">Abandoned</span>
                    <?php else: ?>
                        <span class="badge text-success">Active</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
  <?php endif; ?>
</div>

<?php
include __DIR__ . "/includes/footer.php";
?>
