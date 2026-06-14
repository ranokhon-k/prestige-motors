<?php
declare(strict_types=1);

// ============================================================
// PRESTIGE MOTORS — CRYPTOGRAPHIC SECURITY MODULE
// Topic: "Fake Data Prevention with Conventional Cryptotools"
//
// Provides four security mechanisms:
//   1. JWT  — stateless, signed authentication tokens (HS256)
//   2. HMAC — digital signatures for order integrity
//   3. AES  — symmetric encryption for sensitive data (AES-256-CBC)
//   4. Input validators — prevent quantity/price/ID spoofing
// ============================================================


// ── Cryptographic secrets ────────────────────────────────────
// In production these must come from environment variables,
// not be hardcoded. Keep this file outside the web root or
// protected with .htaccess.

// Secret used to sign and verify JWT tokens (HS256)
define('JWT_SECRET', 'PrestigeMotors-JWT-HS256-Secret-2024-UniProject');

// Secret used to sign order digital signatures (HMAC-SHA256)
define('ORDER_SIGN_SECRET', 'PrestigeMotors-Order-Integrity-Key-2024-UniProject');

// AES-256 key derived from a passphrase via SHA-256 (always 32 bytes)
define('ENCRYPT_KEY', hash('sha256', 'PrestigeMotors-AES256-Passphrase-2024', true));

// JWT lifetime — 1 hour; after this the user must log in again
define('JWT_TTL', 3600);


// ============================================================
// HELPER — Base64URL encoding (RFC 4648 §5, no padding)
// JWT uses base64url instead of standard base64 so tokens are
// safe inside URLs and HTTP headers without extra escaping.
// ============================================================

function base64url_encode(string $data): string
{
    // Replace standard base64 chars that are URL-unsafe, strip padding '='
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode(string $data): string
{
    // Restore standard base64 padding before decoding
    $padded = $data . str_repeat('=', (4 - strlen($data) % 4) % 4);
    return base64_decode(strtr($padded, '-_', '+/'));
}


// ============================================================
// 1. JWT — JSON WEB TOKENS  (RFC 7519, algorithm: HS256)
//
// Structure:  base64url(header) . base64url(payload) . base64url(sig)
// Header:     {"alg":"HS256","typ":"JWT"}
// Payload:    {"user_id":N,"role":"...","iat":timestamp,"exp":timestamp}
// Signature:  HMAC-SHA256(header + "." + payload,  JWT_SECRET)
//
// The signature means: if anyone tampers with the payload the
// verification will fail — protecting user_id and role from
// client-side modification.
// ============================================================

/**
 * Issue a signed JWT for an authenticated user.
 * Called once at login; stored server-side in the PHP session.
 */
function jwt_generate(int $userId, string $role): string
{
    $header  = base64url_encode((string) json_encode([
        'alg' => 'HS256',
        'typ' => 'JWT',
    ]));

    $payload = base64url_encode((string) json_encode([
        'user_id' => $userId,
        'role'    => $role,
        'iat'     => time(),           // issued-at
        'exp'     => time() + JWT_TTL, // expiration
    ]));

    // Signature: HMAC-SHA256 over "header.payload" with our secret
    $sig = base64url_encode(
        hash_hmac('sha256', "{$header}.{$payload}", JWT_SECRET, true)
    );

    return "{$header}.{$payload}.{$sig}";
}

/**
 * Validate a JWT and return its decoded payload claims, or null.
 *
 * Returns null when:
 *   - Token is malformed (wrong number of segments)
 *   - Signature is invalid (token was tampered with)
 *   - Token has expired  (exp < now)
 */
function jwt_validate(string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null; // not a valid JWT
    }

    [$header, $payload, $sig] = $parts;

    // Recompute the expected signature from the received header+payload
    $expected = base64url_encode(
        hash_hmac('sha256', "{$header}.{$payload}", JWT_SECRET, true)
    );

    // hash_equals() compares in constant time to prevent timing attacks
    if (!hash_equals($expected, $sig)) {
        return null; // signature mismatch — token tampered or wrong secret
    }

    $claims = json_decode(base64url_decode($payload), true);
    if (!is_array($claims)) {
        return null; // payload could not be decoded
    }

    // Reject expired tokens — forces re-authentication
    if (!isset($claims['exp']) || $claims['exp'] < time()) {
        return null; // token expired
    }

    return $claims;
}


// ============================================================
// 2. DIGITAL SIGNATURES FOR ORDERS  (HMAC-SHA256)
//
// When an order is created we sign the four fields that define
// its financial and identity integrity:
//   order_id | user_id | total_price | created_at
//
// The signature is stored alongside the order. Every time the
// order details or invoice page is opened, we recompute the
// signature from the DB values and compare.  If a database row
// was edited after placement the hashes will differ.
// ============================================================

/**
 * Compute an HMAC-SHA256 signature for an order.
 * The total is normalised to 2 decimal places so floating-point
 * representation differences across PHP versions cannot cause
 * spurious mismatches.
 */
function order_sign(int $orderId, int $userId, float $total, string $createdAt): string
{
    $totalStr = number_format($total, 2, '.', '');
    $message  = "{$orderId}|{$userId}|{$totalStr}|{$createdAt}";
    return hash_hmac('sha256', $message, ORDER_SIGN_SECRET);
}

/**
 * Verify a stored order signature against current DB values.
 * Returns true  → record is intact.
 * Returns false → record was altered after placement (integrity breach).
 */
function order_verify(string $storedSig, int $orderId, int $userId, float $total, string $createdAt): bool
{
    $expected = order_sign($orderId, $userId, $total, $createdAt);
    return hash_equals($expected, $storedSig); // constant-time comparison
}


// ============================================================
// 3. SYMMETRIC ENCRYPTION — AES-256-CBC  (OpenSSL)
//
// Used to encrypt sensitive shipping / personal data before
// storing it in the database.  Even if the database is
// compromised, the attacker cannot read the plaintext without
// ENCRYPT_KEY.
//
// AES-256-CBC requires:
//   key  = 32 bytes  (provided via ENCRYPT_KEY constant)
//   IV   = 16 random bytes (fresh for every encryption call)
//
// We store both the ciphertext and the IV; the IV is not secret
// but must be unique per encryption.
// ============================================================

/**
 * Encrypt a plaintext string.
 * Returns an associative array:
 *   ['data' => base64(ciphertext), 'iv' => base64(IV)]
 *
 * @throws RuntimeException if OpenSSL encryption fails
 */
function encryptData(string $plaintext): array
{
    // Generate a cryptographically random 16-byte IV for this call
    $iv = random_bytes(16);

    $ciphertext = openssl_encrypt(
        $plaintext,
        'AES-256-CBC',
        ENCRYPT_KEY,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($ciphertext === false) {
        throw new RuntimeException('AES-256-CBC encryption failed: ' . openssl_error_string());
    }

    return [
        'data' => base64_encode($ciphertext),
        'iv'   => base64_encode($iv),
    ];
}

/**
 * Decrypt a base64-encoded AES-256-CBC ciphertext.
 * Returns the plaintext, or an empty string if decryption fails.
 */
function decryptData(string $encryptedData, string $iv): string
{
    $result = openssl_decrypt(
        base64_decode($encryptedData),
        'AES-256-CBC',
        ENCRYPT_KEY,
        OPENSSL_RAW_DATA,
        base64_decode($iv)
    );

    return ($result !== false) ? $result : '';
}


// ============================================================
// 4. INPUT VALIDATION — FAKE DATA PREVENTION
//
// These helpers are the first line of defence against a client
// submitting crafted POST/GET values (negative prices, huge
// quantities, spoofed user IDs, etc.).
//
// All monetary totals and prices are ALWAYS re-read from the
// database — never trusted from user input.  These validators
// are an extra safety net for fields that must come from the
// user (e.g. quantity in the cart).
// ============================================================

/**
 * Validate and return a cart quantity integer.
 * Throws InvalidArgumentException for non-integer, ≤0, or >$max values.
 */
function validate_quantity(mixed $value, int $max = 50): int
{
    $qty = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => $max],
    ]);
    if ($qty === false) {
        throw new InvalidArgumentException(
            "Invalid quantity — must be an integer between 1 and {$max}."
        );
    }
    return $qty;
}

/**
 * Validate and return a positive monetary amount (float).
 * Throws InvalidArgumentException for non-numeric, ≤0, or absurdly large values.
 */
function validate_price(mixed $value, float $max = 10_000_000.0): float
{
    $price = filter_var($value, FILTER_VALIDATE_FLOAT);
    if ($price === false || $price <= 0.0 || $price > $max) {
        throw new InvalidArgumentException('Invalid price value — out of expected range.');
    }
    return round($price, 2);
}

/**
 * Validate and return a positive integer user ID.
 * Prevents user-ID spoofing via crafted POST parameters.
 */
function validate_user_id(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($id === false) {
        throw new InvalidArgumentException('Invalid user ID.');
    }
    return $id;
}
