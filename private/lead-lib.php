<?php
declare(strict_types=1);

function tg_private_dir(): string
{
    $custom = getenv('TOPGREEN_PRIVATE_DIR');
    return $custom !== false && $custom !== ''
        ? rtrim($custom, '/')
        : __DIR__;
}

function tg_prepare_storage(): bool
{
    umask(0077);
    foreach ([tg_private_dir(), tg_private_dir() . '/pending', tg_private_dir() . '/archive'] as $dir) {
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            return false;
        }
    }
    return true;
}

function tg_config(): ?array
{
    $path = tg_private_dir() . '/config.php';
    if (!is_file($path)) return null;
    $config = require $path;
    if (!is_array($config)) return null;
    if (!empty($config['make_webhook_url'])) {
        $url = parse_url($config['make_webhook_url']);
        if (!$url || ($url['scheme'] ?? '') !== 'https' ||
            !preg_match('/^hook\.[a-z0-9-]+\.make\.com$/', $url['host'] ?? '')) return null;
    } else {
        if (empty($config['webhook_url']) || empty($config['token'])) return null;
        $url = parse_url($config['webhook_url']);
        if (!$url || ($url['scheme'] ?? '') !== 'https' || ($url['host'] ?? '') !== 'script.google.com') return null;
    }
    return $config;
}

function tg_response(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function tg_clean_string($value, int $max): string
{
    if (!is_string($value)) return '';
    $value = trim($value);
    if ($value === '' || strlen($value) > $max || preg_match('/[\x00-\x1f\x7f]/', $value)) return '';
    return $value;
}

function tg_http(string $url, ?string $body): array
{
    if (!function_exists('curl_init')) return [0, '', ''];
    $location = '';
    $handle = curl_init($url);
    if ($handle === false) return [0, '', ''];
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$location): int {
            if (stripos($line, 'Location:') === 0) $location = trim(substr($line, 9));
            return strlen($line);
        },
    ]);
    if ($body !== null) {
        curl_setopt($handle, CURLOPT_POST, true);
        curl_setopt($handle, CURLOPT_HTTPHEADER, ['Content-Type: application/json; charset=utf-8']);
        curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
    }
    $result = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    return [$status, is_string($result) ? $result : '', $location];
}

function tg_send_to_sheet(array $lead, array $config): bool
{
    $body = json_encode(['token' => $config['token'], 'lead' => $lead], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) return false;
    [$status, $response, $location] = tg_http($config['webhook_url'], $body);
    if (in_array($status, [301, 302, 303], true)) {
        $redirect = parse_url($location);
        if (!$redirect || ($redirect['scheme'] ?? '') !== 'https' ||
            ($redirect['host'] ?? '') !== 'script.googleusercontent.com') return false;
        [$status, $response] = tg_http($location, null);
    }
    if ($status !== 200) return false;
    $result = json_decode($response, true);
    return is_array($result) && ($result['ok'] ?? false) === true &&
        ($result['id'] ?? '') === $lead['id'];
}

function tg_send_to_make(array $lead, array $config): bool
{
    $body = json_encode(['source' => 'lp'] + $lead, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) return false;
    [$status, $response] = tg_http($config['make_webhook_url'], $body);
    return $status === 200 && trim($response) === 'Accepted';
}

function tg_deliver_pending(string $path, array $config): bool
{
    $handle = @fopen($path, 'rb');
    if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
        if (is_resource($handle)) fclose($handle);
        return false;
    }
    $lead = json_decode(stream_get_contents($handle), true);
    $sent = is_array($lead) && isset($lead['id']) &&
        (!empty($config['make_webhook_url'])
            ? tg_send_to_make($lead, $config)
            : tg_send_to_sheet($lead, $config));
    if ($sent) {
        $target = tg_private_dir() . '/archive/' . basename($path);
        $sent = rename($path, $target);
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return $sent;
}
