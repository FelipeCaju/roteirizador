<?php
declare(strict_types=1);

require_once __DIR__ . '/version.php';

date_default_timezone_set('America/Sao_Paulo');

function routerLoadEnvironment(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $projectRoot = dirname(__DIR__);
    $envPath = $projectRoot . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($envPath)) {
        return;
    }

    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if ($key !== '' && (getenv($key) === false || getenv($key) === '')) {
            $value = trim($value, "\"'");
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

function routerEnv(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return $value === false || $value === '' ? $default : $value;
}

routerLoadEnvironment();

const ROUTER_APP_NAME = 'Track7';
define('ROUTER_DB_HOST', routerEnv('ROTEIRIZADOR_DB_HOST', 'localhost'));
define('ROUTER_DB_NAME', routerEnv('ROTEIRIZADOR_DB_NAME', 'roteirizador_dev'));
define('ROUTER_DB_USER', routerEnv('ROTEIRIZADOR_DB_USER', ''));
define('ROUTER_DB_PASS', routerEnv('ROTEIRIZADOR_DB_PASS', ''));

function routerBasePath(): string
{
    $configured = trim((string) routerEnv('APP_URL', ''));
    if ($configured !== '') {
        $parts = parse_url($configured);
        if (is_array($parts) && isset($parts['scheme'], $parts['host']) && in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)) {
            return rtrim((string) ($parts['path'] ?? ''), '/');
        }
        if (str_starts_with($configured, '/')) {
            return rtrim($configured, '/');
        }
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $directory = str_replace('\\', '/', dirname($script));
    return $directory === '/' || $directory === '.' ? '' : rtrim($directory, '/');
}

function routerUrl(string $path = ''): string
{
    return rtrim(routerBasePath(), '/') . '/' . ltrim($path, '/');
}

function routerAbsoluteUrl(string $path = ''): string
{
    $configured = trim((string) routerEnv('APP_URL', ''));
    if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL)) {
        return rtrim($configured, '/') . '/' . ltrim($path, '/');
    }
    $host = preg_replace('/[^A-Za-z0-9.:-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $host . routerUrl($path);
}
