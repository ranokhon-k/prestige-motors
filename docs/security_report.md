# Fake Data Prevention with Conventional Cryptotools in Prestige Motors

**Project:** Prestige Motors — Luxury Vehicle Marketplace  
**Stack:** PHP 8, MySQL, PDO, HTML/CSS  
**Topic:** Web Application Security — University Report  

---

## 1. Overview

Prestige Motors handles high-value vehicle transactions. Without cryptographic protection, an attacker could:

- Forge authentication tokens to impersonate other users or administrators.
- Intercept the checkout form and submit a manipulated price (e.g., change €120,000 to €1).
- Directly edit a database row after order placement to change the recorded total.
- Read a stolen database backup and obtain personal shipping addresses in plaintext.

This report describes four complementary cryptographic mechanisms integrated into the existing application that together prevent these attacks.

---

## 2. JWT Authentication (JSON Web Tokens — RFC 7519)

### 2.1 What is a JWT?

A JSON Web Token is a compact, self-contained token that proves a user's identity without requiring a database lookup on every request. It consists of three base64url-encoded segments separated by dots:

```
BASE64URL(header) . BASE64URL(payload) . BASE64URL(signature)
```

| Segment   | Content |
|-----------|---------|
| Header    | `{"alg":"HS256","typ":"JWT"}` |
| Payload   | `{"user_id":7,"role":"user","iat":1718300000,"exp":1718303600}` |
| Signature | `HMAC-SHA256(header + "." + payload, SECRET_KEY)` |

### 2.2 Algorithm: HS256

HS256 means **H**MAC with **S**HA-**256**. The server uses a secret key (known only to itself) to sign the header+payload string. Anyone can read the payload (it is base64-encoded, not encrypted), but **only the server can produce or verify a valid signature**.

### 2.3 How it is used in Prestige Motors

**Login (`public/login.php`):**
```php
$_SESSION["jwt"] = jwt_generate((int)$user["id"], (string)$user["role"]);
```
After password verification, a JWT is generated and stored in the PHP session. The payload carries `user_id`, `role`, `iat` (issued-at), and `exp` (expiry, 1 hour from issue).

**Every protected page (`config/auth.php` → `require_login()`):**
```php
$claims = jwt_validate($_SESSION['jwt']);
if ($claims === null) { /* force re-login */ }
if ($claims['user_id'] !== $sessionUserId) { /* tamper detected */ }
```
The token signature is re-verified and the expiry is checked. If someone manipulates the session variables (`user_id`, `role`) directly, the JWT claims will no longer match and the request is rejected.

### 2.4 Security properties

| Threat | Protection |
|--------|------------|
| Session hijack + user_id manipulation | JWT signature mismatch → forced re-login |
| Privilege escalation (changing `role` in session) | JWT `role` claim checked against session → mismatch → rejected |
| Permanent sessions | `exp` field enforces 1-hour lifetime |
| Timing attack on signature comparison | `hash_equals()` used — constant-time comparison |

---

## 3. Digital Signatures for Vehicle Orders (HMAC-SHA256)

### 3.1 What is a digital signature?

A digital signature is a cryptographic proof that a piece of data was created by a party holding a specific key and has not been modified since. In this project we use **HMAC-SHA256** (Hash-based Message Authentication Code with SHA-256).

```
signature = HMAC-SHA256(message, ORDER_SIGN_SECRET)
```

### 3.2 What is signed?

The four fields that define the financial identity of an order:

```
message = "order_id|user_id|total_price|created_at"
example = "42|7|119500.00|2024-06-14 15:30:00"
```

The total is normalised to two decimal places with `number_format($total, 2, '.', '')` to prevent floating-point representation differences from causing false failures.

### 3.3 When the signature is created

In `public/order_place.php`, inside the database transaction, after all order rows are inserted:

```php
// Read back the MySQL-assigned created_at timestamp
$orderCreatedAt = $tsStmt->fetchColumn();

// Sign the four core fields
$orderSignature = order_sign($orderId, $userId, $finalTotal, $orderCreatedAt);

// Persist alongside the order row
UPDATE orders SET signature = ? WHERE id = ?
```

### 3.4 When the signature is verified

Every time an order details or invoice page is opened:

```php
$signatureValid = order_verify(
    $order['signature'],   // stored in DB
    $order['id'],          // re-read from DB
    $order['user_id'],     // re-read from DB
    $order['total'],       // re-read from DB
    $order['created_at']   // re-read from DB
);
```

If any of the four signed fields were edited in the database (e.g., `total` changed from 119500 to 1), the recomputed HMAC will not match the stored one, and the page displays:

> **⚠️ Warning: Order integrity compromised**

This is visible on:
- `public/order_details.php` (customer view)
- `public/invoice.php` (printable invoice)
- `admin/order_details.php` (back-office)

### 3.5 Security properties

| Threat | Protection |
|--------|------------|
| DBA manually edits `total` in phpMyAdmin | Signature mismatch — alert shown immediately |
| SQL injection altering order amounts | Post-write signature no longer matches |
| Replaying a different order's signature | Signature binds to specific `order_id` — replay fails |
| Timing attack on comparison | `hash_equals()` used throughout |

---

## 4. Encryption of Sensitive Data (AES-256-CBC)

### 4.1 Algorithm: AES-256-CBC

**AES** (Advanced Encryption Standard) with a **256-bit key** in **CBC** (Cipher Block Chaining) mode is the industry-standard symmetric cipher.

- **Key:** 32 bytes derived from a passphrase via SHA-256 (`ENCRYPT_KEY` constant).
- **IV (Initialisation Vector):** 16 cryptographically random bytes generated fresh for every encryption call using `random_bytes(16)`. The IV ensures that the same plaintext encrypts to a different ciphertext each time, defeating frequency analysis.

### 4.2 What is encrypted?

The customer's shipping address (first name, last name, street, city, ZIP, country) is assembled from checkout POST fields and encrypted before being stored in the `orders` table:

```php
$enc = encryptData($shippingPlaintext);
// Stores: orders.shipping_address_encrypted  (base64 ciphertext)
//         orders.shipping_iv                 (base64 IV)
```

### 4.3 Helper functions

```php
// In config/security.php

function encryptData(string $plaintext): array
{
    $iv         = random_bytes(16);                         // fresh random IV
    $ciphertext = openssl_encrypt($plaintext, 'AES-256-CBC',
                      ENCRYPT_KEY, OPENSSL_RAW_DATA, $iv);
    return ['data' => base64_encode($ciphertext),
            'iv'   => base64_encode($iv)];
}

function decryptData(string $encryptedData, string $iv): string
{
    return openssl_decrypt(base64_decode($encryptedData),
               'AES-256-CBC', ENCRYPT_KEY, OPENSSL_RAW_DATA,
               base64_decode($iv)) ?: '';
}
```

### 4.4 Security properties

| Threat | Protection |
|--------|------------|
| Database backup leaked / stolen | Shipping addresses are ciphertext; unreadable without `ENCRYPT_KEY` |
| Same address appears as different ciphertext | Random IV per call — prevents pattern analysis |
| Brute-force the key | AES-256 has 2²⁵⁶ possible keys — computationally infeasible |

---

## 5. Fake Data Prevention

### 5.1 Price and total manipulation

The most common web-shop attack: a customer intercepts the checkout form with a proxy (e.g., Burp Suite), changes the hidden `total` or `price` fields to `0.01`, and submits.

**Protection in `public/order_place.php`:**

```php
// Reject any POST request that tries to submit price/total fields
if (isset($_POST["price"]) || isset($_POST["total"]) || isset($_POST["amount"])) {
    http_response_code(400);
    die("Rejected: price manipulation attempt detected.");
}

// Prices and quantities are read EXCLUSIVELY from the database
$cartStmt = $pdo->prepare("
    SELECT ci.product_id, ci.quantity,
           p.name, p.price, p.stock      -- price from products table, NOT from POST
    FROM cart_items ci
    JOIN products p ON ci.product_id = p.id
    WHERE ci.user_id = ?
    FOR UPDATE                           -- row-level lock prevents race conditions
");
```

The `total` is recalculated server-side from DB-sourced unit prices multiplied by DB-sourced quantities. No client-supplied number ever enters the calculation.

### 5.2 Stock manipulation

A customer cannot order more units than are in stock. Checked at two layers:

1. **Cart layer** (`public/cart_add.php`, `public/cart_update.php`): stock is read from the DB before the cart is updated; adding more than available stock is blocked.
2. **Order layer** (`public/order_place.php`): inside a `FOR UPDATE` transaction, stock is verified again, and the UPDATE uses an atomic `stock = stock - qty WHERE stock >= qty`. If `rowCount() === 0`, the transaction rolls back.

### 5.3 User ID spoofing

```php
// User ID always comes from the session (server-side), never from POST/GET
$userId = (int)$_SESSION["user"]["id"];
```

Combined with the JWT validation in `require_login()`, there is a double guarantee: the session is tied to an authenticated JWT, and the user ID inside the order is drawn from that verified session.

### 5.4 Quantity validation helpers

`config/security.php` provides `validate_quantity()` and `validate_price()` for any future endpoint that needs to accept these values from user input:

```php
$qty = validate_quantity($_POST['qty']);     // 1..50, integer only
$price = validate_price($_POST['price']);    // positive float, ≤10,000,000
```

These use PHP's `filter_var` with strict range options and throw `InvalidArgumentException` on violation.

### 5.5 Existing protections retained

| Mechanism | Status |
|-----------|--------|
| `password_hash()` / `password_verify()` | Unchanged — bcrypt remains |
| PDO prepared statements | Unchanged — all queries parameterised |
| Session-based access control | Unchanged — upgraded with JWT layer |
| CSRF: POST-only endpoints | Unchanged |
| XSS: `htmlspecialchars()` on all output | Unchanged |

---

## 6. Database Changes

Only additive changes (no columns removed or modified):

```sql
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS signature VARCHAR(64) NULL;

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS shipping_address_encrypted TEXT NULL;

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS shipping_iv VARCHAR(64) NULL;
```

Orders placed before the migration have `NULL` in these columns. The verification code handles this gracefully (shows neither a pass nor a fail banner for legacy orders).

---

## 7. Files Modified / Created

| File | Change |
|------|--------|
| `config/security.php` | **NEW** — all cryptographic functions and constants |
| `database/migrations/002_security_columns.sql` | **NEW** — ALTER TABLE statements |
| `config/auth.php` | **MODIFIED** — loads security.php; JWT validation in `require_login()` |
| `public/login.php` | **MODIFIED** — generates JWT on successful login |
| `public/order_place.php` | **MODIFIED** — signs order, encrypts shipping, rejects injected price fields |
| `public/order_details.php` | **MODIFIED** — verifies order signature, shows integrity banner |
| `public/invoice.php` | **MODIFIED** — verifies order signature, shows integrity banner |
| `admin/order_details.php` | **MODIFIED** — verifies order signature, shows admin status |

---

## 8. How to demonstrate for the oral exam

### JWT demo
1. Log in — a JWT is stored in `$_SESSION['jwt']`.
2. Open `phpMyAdmin → Sessions` (or use `var_dump($_SESSION)` on a debug page) and show the three-segment token.
3. Decode the middle segment (base64url) on [jwt.io](https://jwt.io) to reveal `user_id`, `role`, `iat`, `exp`.
4. Modify `user_id` in the session — the JWT claim check in `require_login()` immediately redirects to login with `?reason=tampered`.

### Digital Signature demo
1. Place a test order — note the `signature` column in the `orders` table.
2. Open `phpMyAdmin` and change `total` from e.g. `119500.00` to `1.00`.
3. Reload `/public/order_details.php?id=N` — the red warning banner appears.

### Encryption demo
1. After placing an order, inspect `orders.shipping_address_encrypted` in phpMyAdmin — it is base64 ciphertext, unreadable.
2. Show `decryptData($enc, $iv)` in a test script to recover the plaintext.

### Fake data prevention demo
1. Fill the checkout form, intercept with browser DevTools → Network tab.
2. Replay the request with an extra POST field `total=0.01`.
3. The server returns HTTP 400: "Rejected: price manipulation attempt detected."
