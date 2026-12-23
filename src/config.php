<?php
declare(strict_types=1);

/**
 * Minimal .env parser (KEY=VALUE per line, # comments, optional quotes).
 * We avoid Composer/dotenv so the project runs on a plain XAMPP install.
 */
function load_env(string $path): array
{
    $vars = [];
    if (!is_file($path)) {
        return $vars;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        $len = strlen($val);
        if ($len >= 2 && ($val[0] === '"' || $val[0] === "'") && $val[$len - 1] === $val[0]) {
            $val = substr($val, 1, -1);
        }
        $vars[$key] = $val;
    }
    return $vars;
}

/** Read a config value. Values come from .env, then real environment, then defaults. */
function config(string $key)
{
    static $cfg = null;
    if ($cfg === null) {
        $env = load_env(dirname(__DIR__) . '/.env');
        $get = function (string $k, string $default) use ($env): string {
            if (array_key_exists($k, $env)) {
                return $env[$k];
            }
            $v = getenv($k);
            return $v === false ? $default : $v;
        };
        $cfg = [
            'app_env'             => $get('APP_ENV', 'development'),
            'db_host'             => $get('DB_HOST', '127.0.0.1'),
            'db_port'             => (int) $get('DB_PORT', '3306'),
            'db_name'             => $get('DB_NAME', 'visitor_slideshow'),
            'db_user'             => $get('DB_USER', 'root'),
            'db_pass'             => $get('DB_PASS', ''),
            'app_secret'          => $get('APP_SECRET', ''),
            'display_key'         => $get('DISPLAY_KEY', ''),
            'display_seconds'     => max(2, (int) $get('DISPLAY_SECONDS', '8')),
            'poll_seconds'        => max(1, (int) $get('POLL_SECONDS', '3')),
            'max_previous_photos' => max(0, (int) $get('MAX_PREVIOUS_PHOTOS', '10')),
            'max_file_mb'         => max(1, (int) $get('MAX_FILE_MB', '5')),
            'max_files'           => max(1, (int) $get('MAX_FILES', '5')),
            'retention_days'      => max(1, (int) $get('RETENTION_DAYS', '30')),
            'storage_dir'         => dirname(__DIR__) . '/storage/uploads',
            'consent_version'     => '2026-12-v1',
        ];
    }
    if (!array_key_exists($key, $cfg)) {
        throw new InvalidArgumentException("Unknown config key: $key");
    }
    return $cfg[$key];
}

/** Refuse to run with missing or placeholder secrets. */
function assert_secrets_configured(): void
{
    foreach (['app_secret', 'display_key'] as $k) {
        $v = (string) config($k);
        if (strlen($v) < 12 || str_starts_with($v, 'change-me')) {
            http_response_code(500);
            exit('Server not configured: set ' . strtoupper($k) . ' in .env (see .env.example).');
        }
    }
}
