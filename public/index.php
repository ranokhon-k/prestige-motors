<?php
declare(strict_types=1);



require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../includes/product_card.php";

$storeCountry = "Italy";

// Get the product categories used by the filter menu.
$categories = $pdo->query("SELECT DISTINCT category FROM products ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
if (empty($categories)) {
    $categories = [];
}
array_unshift($categories, "All");

// Read the selected category from the URL and fall back to "All".
$selected = trim((string)($_GET["category"] ?? "All"));
if (!in_array($selected, $categories, true)) {
  $selected = "All";
}

// Get products for the selected category.
if ($selected === "All") {
  $stmt = $pdo->query("
    SELECT id, name, description, price, image_url, category, item_condition, stock
    FROM products
    ORDER BY id DESC
  ");
} else {
  $stmt = $pdo->prepare("
    SELECT id, name, description, price, image_url, category, item_condition, stock
    FROM products
    WHERE category = ?
    ORDER BY id DESC
  ");
  $stmt->execute([$selected]);
}
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);


$loggedIn = is_logged_in();

// Get wishlist product IDs so the heart button shows the correct state.
$wishIds = [];
if ($loggedIn) {
  $stmtW = $pdo->prepare("SELECT product_id FROM wishlist WHERE user_id = ?");
  $stmtW->execute([$_SESSION["user"]["id"]]);
  $wishIds = array_map(fn($r) => (int)$r["product_id"], $stmtW->fetchAll(PDO::FETCH_ASSOC));
}

include __DIR__ . "/../includes/header.php";
?>

<!-- Page hero -->
<section class="hero">
  <div class="heroBg"></div>
  <div class="heroOverlay"></div>

  <div class="heroContent">
    <h2 class="heroTitle">Drive Your Dream Car.</h2>

<p class="heroSub">
  Discover luxury, performance and elegance from the world's most prestigious automotive brands.
</p>
    <div>
      <a class="btn btnPrimary" href="#products"><?= t("shop") ?></a>
    </div>
  </div>
</section>

<!-- Feature highlight -->
<div class="features">
  <div class="feature text-center">
    <p class="featureText">Experience a new level of luxury and performance. Explore premium vehicles designed for comfort, innovation and unforgettable driving experiences.</p>
  </div>
</div>

<!-- Product catalog -->
<div class="sectionHeader" id="products">
    <div>
        <h2 class="sectionTitle"><?= t("catalog") ?></h2>
        <p class="sectionSub"><?= t("filter_by") ?>: <b><?= htmlspecialchars($selected) ?></b></p>
    </div>
    
    <form class="filter" method="GET">
        <input type="hidden" name="lang" value="<?= htmlspecialchars($lang) ?>">
        <select name="category" aria-label="Category" class="btn">
          <?php foreach ($categories as $c): ?>
            <option value="<?= htmlspecialchars($c) ?>" <?= $selected === $c ? "selected" : "" ?>>
              <?= htmlspecialchars($c) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button class="btn btnPrimary" type="submit"><?= t("go") ?></button>
    </form>
</div>

<?php if (empty($products)): ?>
  <div class="card p-4 text-center">
    <p class="cardDesc"><?= t("no_products") ?></p>
    <a href="?category=All" class="btn"><?= t("view_all") ?></a>
  </div>
<?php else: ?>
  <div class="grid">
    <?php foreach ($products as $p): ?>
      <?php render_product_card($p, $loggedIn, $wishIds); ?>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- About Prestige Motors-->
<div class="mt-lg"></div>
<div class="sectionHeader">
    <h2 class="sectionTitle"><h2 class="sectionTitle">About Prestige Motors</h2></h2>
</div>

<div class="card about-card">
    <h3 class="cardTitle">Welcome to Prestige Motors</h3>
    <p class="cardDesc">
Prestige Motors is a luxury vehicle marketplace offering premium cars from the world's leading manufacturers.
</p>

<p class="cardDesc">
Our collection includes sports cars, luxury sedans, SUVs and exclusive performance vehicles carefully selected for quality and reliability.
</p>

<div class="mt-sm"></div>

<h3 class="cardTitle">
Why Choose Prestige Motors
</h3>

<ul class="list-disc list-indent list-muted list-spaced mb-md">

<li>Premium vehicle selection</li>

<li>Verified vehicle history</li>

<li>Competitive pricing</li>

<li>Nationwide delivery</li>

<li>Luxury and sports car specialists</li>

<li>Professional customer support</li>

<li>Secure purchasing process</li>

</ul>

<div class="mt-sm"></div>

<h3 class="cardTitle">
Customer Support
</h3>

<p class="cardDesc">
Our automotive specialists help customers choose the perfect vehicle based on budget, performance and lifestyle preferences.
</p>

<ul class="list-disc list-indent list-muted">

<li>Answer your questions</li>

<li>Help choose the right vehicle</li>

<li>Explain vehicle specifications</li>

<li>Assist with financing and purchasing</li>

</ul>
</div>

<div class="mt-lg"></div>

<?php
include __DIR__ . "/../includes/footer.php";
?>
