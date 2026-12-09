<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function aadhaar_keys(): array
{
    $crypto = app_config()['crypto'];
    $encHex = $crypto['aadhaar_enc_key_hex'];
    $hmacHex = $crypto['aadhaar_hmac_key_hex'];

    if (!preg_match('/^[0-9a-fA-F]{64}$/', $encHex)) {
        throw new RuntimeException('AADHAAR_ENC_KEY must be a 64-character hex string configured in .env.');
    }
    if (!preg_match('/^[0-9a-fA-F]{64}$/', $hmacHex)) {
        throw new RuntimeException('AADHAAR_HMAC_KEY must be a 64-character hex string configured in .env.');
    }

    return [
        'enc' => hex2bin($encHex),
        'hmac' => hex2bin($hmacHex),
    ];
}

function normalize_aadhaar(string $raw): string
{
    return preg_replace('/\D+/', '', trim($raw)) ?? '';
}

function is_valid_aadhaar(string $raw): bool
{
    $digits = normalize_aadhaar($raw);
    return preg_match('/^\d{12}$/', $digits) === 1;
}

function encrypt_aadhaar(string $raw): string
{
    $digits = normalize_aadhaar($raw);
    if (!is_valid_aadhaar($digits)) {
        throw new InvalidArgumentException('Aadhaar number must be exactly 12 digits.');
    }

    $keys = aadhaar_keys();
    $iv = random_bytes(16);
    $ciphertext = openssl_encrypt($digits, 'AES-256-CBC', $keys['enc'], OPENSSL_RAW_DATA, $iv);
    if ($ciphertext === false) {
        throw new RuntimeException('Failed to encrypt Aadhaar number.');
    }

    return base64_encode($iv . $ciphertext);
}

function decrypt_aadhaar(?string $encoded): ?string
{
    if ($encoded === null || trim($encoded) === '') {
        return null;
    }

    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) <= 16) {
        return null;
    }

    $keys = aadhaar_keys();
    $iv = substr($raw, 0, 16);
    $ciphertext = substr($raw, 16);
    $plain = openssl_decrypt($ciphertext, 'AES-256-CBC', $keys['enc'], OPENSSL_RAW_DATA, $iv);

    return $plain === false ? null : $plain;
}

function hash_aadhaar(string $raw): string
{
    $digits = normalize_aadhaar($raw);
    if (!is_valid_aadhaar($digits)) {
        throw new InvalidArgumentException('Aadhaar number must be exactly 12 digits.');
    }
    $keys = aadhaar_keys();
    return hash_hmac('sha256', $digits, $keys['hmac']);
}

function mask_aadhaar(?string $digits): string
{
    if ($digits === null || strlen($digits) < 4) {
        return 'Not Verified';
    }
    return 'XXXX-XXXX-' . substr($digits, -4);
}
