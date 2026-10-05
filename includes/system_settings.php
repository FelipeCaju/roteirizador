<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

function routerSystemSetting(string $key): ?array
{
    $stmt = routerDb()->prepare('SELECT setting_value, is_encrypted FROM system_settings WHERE setting_key=? LIMIT 1');
    $stmt->execute([$key]);
    return $stmt->fetch() ?: null;
}

function routerSystemSettingValue(string $key): ?string
{
    $setting = routerSystemSetting($key);
    if (!$setting) return null;
    return (int) $setting['is_encrypted'] === 1 ? routerDecryptSetting((string) $setting['setting_value']) : (string) $setting['setting_value'];
}

function routerSettingCipherKey(): string
{
    $secret = (string) routerEnv('ROTEIRIZADOR_CONFIG_ENCRYPTION_KEY', '');
    if ($secret === '') throw new RuntimeException('Defina ROTEIRIZADOR_CONFIG_ENCRYPTION_KEY no .env antes de salvar a chave da Evolution API.');
    return hash('sha256', $secret, true);
}

function routerEncryptSetting(string $value): string
{
    if (!function_exists('openssl_encrypt')) throw new RuntimeException('Extensão OpenSSL indisponível para cifrar a configuração.');
    $nonce = random_bytes(12);$tag = '';
    $cipher = openssl_encrypt($value, 'aes-256-gcm', routerSettingCipherKey(), OPENSSL_RAW_DATA, $nonce, $tag);
    if ($cipher === false) throw new RuntimeException('Não foi possível cifrar a configuração.');
    return base64_encode($nonce . $tag . $cipher);
}

function routerDecryptSetting(string $value): string
{
    if (!function_exists('openssl_decrypt')) throw new RuntimeException('Extensão OpenSSL indisponível para ler a configuração.');
    $raw = base64_decode($value, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('Configuração cifrada inválida.');
    $nonce = substr($raw, 0, 12);$tag = substr($raw, 12, 16);$cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', routerSettingCipherKey(), OPENSSL_RAW_DATA, $nonce, $tag);
    if ($plain === false) throw new RuntimeException('Não foi possível ler a configuração cifrada.');
    return $plain;
}

function routerSaveSystemSetting(string $key, string $value, bool $encrypted, int $userId): void
{
    $stored = $encrypted ? routerEncryptSetting($value) : $value;
    routerDb()->prepare('INSERT INTO system_settings(setting_key,setting_value,is_encrypted,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),is_encrypted=VALUES(is_encrypted),updated_by=VALUES(updated_by),updated_at=CURRENT_TIMESTAMP')->execute([$key, $stored, $encrypted ? 1 : 0, $userId]);
}
