<?php
declare(strict_types=1);

// Load the cryptographic security module first — jwt_validate() is
// needed inside require_login() below.
require_once __DIR__ . "/security.php";

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

require_once __DIR__ . "/lang.php";

/** True if logged in */
function is_logged_in(): bool
{
  return isset($_SESSION["user"]) && is_array($_SESSION["user"]);
}

/** Current user */
function current_user(): ?array
{
  return $_SESSION["user"] ?? null;
}

/** Force login — also validates the JWT stored in the session.
 *
 * JWT validation adds a second integrity layer on top of the PHP
 * session: even if session data were somehow manipulated, the JWT
 * signature (HMAC-SHA256) would fail verification because the
 * attacker does not have JWT_SECRET.
 *
 * Flow:
 *   1. Check session exists (existing behaviour).
 *   2. Verify JWT signature and expiry.
 *   3. Confirm JWT claims (user_id, role) match session values —
 *      prevents a token-substitution attack.
 */
function require_login(): void
{
  if (!is_logged_in()) {
    header("Location: /ecommerce/public/login.php");
    exit;
  }

  // ── JWT validation ───────────────────────────────────────────
  $token = $_SESSION['jwt'] ?? '';

  if ($token === '') {
    // No JWT in session (user logged in before JWT was introduced).
    // Force re-login so a fresh token is issued.
    logout_user();
    header("Location: /ecommerce/public/login.php?reason=session_expired");
    exit;
  }

  $claims = jwt_validate($token);

  if ($claims === null) {
    // Token expired or signature is invalid — force re-login.
    logout_user();
    header("Location: /ecommerce/public/login.php?reason=session_expired");
    exit;
  }

  // Ensure the JWT claims still match what is stored in the session.
  // This prevents a user from swapping their token for another user's.
  $sessionUserId = (int)($_SESSION['user']['id']   ?? 0);
  $sessionRole   = (string)($_SESSION['user']['role'] ?? '');

  if ($claims['user_id'] !== $sessionUserId || $claims['role'] !== $sessionRole) {
    logout_user();
    header("Location: /ecommerce/public/login.php?reason=tampered");
    exit;
  }
  // ── End JWT validation ───────────────────────────────────────
}

/** Redirect away from login/register if already logged in */
function redirect_if_logged_in(): void
{
  if (is_logged_in()) {
    header("Location: /ecommerce/public/index.php");
    exit;
  }
}

/** Admin-only */
function require_admin(): void
{
  require_login();
  $role = $_SESSION["user"]["role"] ?? "user";
  if ($role !== "admin") {
    http_response_code(403);
    die("Admins only");
  }
}

/** Logout */
function logout_user(): void
{
  $_SESSION = [];

  if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
      session_name(),
      "",
      time() - 42000,
      $params["path"],
      $params["domain"] ?? "",
      $params["secure"] ?? false,
      $params["httponly"] ?? true
    );
  }

  session_destroy();
}
