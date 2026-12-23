<?php
declare(strict_types=1);

/** Escape for HTML output. */
function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();
    }
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_valid($token): bool
{
    start_session();
    return is_string($token)
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

/* ---------- Visitor identity ---------- */

function normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function is_valid_email(string $email): bool
{
    $email = normalize_email($email);
    return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Keyed hash of the email. Same email (any case/whitespace) => same hash,
 * so we can recognise returning visitors without storing their address.
 */
function email_hash(string $email, string $secret): string
{
    return hash_hmac('sha256', normalize_email($email), $secret);
}

/** Strip control characters and collapse whitespace. Invalid UTF-8 becomes ''. */
function normalize_name(string $name): string
{
    // Whitespace first (so "Ana\tMaria" keeps its space), then other control chars.
    $name = preg_replace('/\s+/u', ' ', $name);
    $name = $name === null ? null : preg_replace('/[\p{Cc}\p{Cf}]/u', '', $name);
    if ($name === null) {
        return '';
    }
    return trim($name);
}

function is_valid_name(string $name): bool
{
    $len = mb_strlen($name, 'UTF-8');
    return $len >= 1 && $len <= 50;
}

/** Only the first name is ever shown on the public screen. */
function first_name(string $name): string
{
    $parts = explode(' ', normalize_name($name));
    return $parts[0];
}

/* ---------- Tokens ---------- */

function new_token(): string
{
    return bin2hex(random_bytes(16)); // 128 bits: not guessable
}

function token_hash(string $token): string
{
    return hash('sha256', $token);
}

function display_key_valid($key): bool
{
    $expected = (string) config('display_key');
    return is_string($key) && $expected !== '' && hash_equals($expected, $key);
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}
