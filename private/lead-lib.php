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
    $hasSheet = !empty($config['webhook_url']) || !empty($config['token']);
    $hasMake = !empty($config['make_webhook_url']);
    if (!$hasSheet && !$hasMake) return null;
    if ($hasSheet) {
        if (empty($config['webhook_url']) || empty($config['token'])) return null;
        $url = parse_url($config['webhook_url']);
        if (!$url || ($url['scheme'] ?? '') !== 'https' || ($url['host'] ?? '') !== 'script.google.com') return null;
    }
    if ($hasMake) {
        $url = parse_url($config['make_webhook_url']);
        if (!$url || ($url['scheme'] ?? '') !== 'https' ||
            !preg_match('/^hook\.[a-z0-9-]+\.make\.com$/', $url['host'] ?? '')) return null;
    }
    return $config;
}

/**
 * Destinos ligados no config.php, na ordem de envio. O Make vem primeiro
 * porque é ele que dispara o WhatsApp do controle de leads.
 */
function tg_destinations(array $config): array
{
    $destinations = [];
    if (!empty($config['make_webhook_url'])) $destinations['make'] = 'tg_send_to_make';
    if (!empty($config['webhook_url'])) $destinations['sheet'] = 'tg_send_to_sheet';
    return $destinations;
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

function tg_clean_page_url($value): string
{
    $url = tg_clean_string($value, 500);
    return preg_match('#^https://(www\.)?topgreenseg\.com\.br/#', $url) ? $url : '';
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

/** Monta o JSON no formato combinado para o cenário de leads da LP no Make. */
function tg_make_payload(array $lead): array
{
    try {
        $createdAt = (new DateTimeImmutable((string) ($lead['received_at'] ?? 'now')))
            ->setTimezone(new DateTimeZone('America/Sao_Paulo'))
            ->format('c');
    } catch (Exception $e) {
        $createdAt = gmdate('c');
    }
    $payload = [
        'lead_id' => (string) $lead['id'],
        'created_at' => $createdAt,
        'nome' => (string) ($lead['nome'] ?? ''),
        'whats' => '55' . preg_replace('/\D/', '', (string) ($lead['whats'] ?? '')),
        'marca' => (string) ($lead['marca'] ?? ''),
        'modelo' => (string) ($lead['modelo'] ?? ''),
        'ano' => (int) ($lead['ano'] ?? 0),
    ];
    // Sempre enviados (vazios quando não houver), para o Make manter a mesma estrutura.
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'page_url'] as $key) {
        $payload[$key] = (string) ($lead[$key] ?? '');
    }
    return $payload;
}

function tg_send_to_make(array $lead, array $config): bool
{
    $body = json_encode(tg_make_payload($lead), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) return false;
    [$status] = tg_http($config['make_webhook_url'], $body);
    return $status >= 200 && $status < 300;
}

/**
 * Envia o lead para cada destino ligado que ainda não o recebeu. O que já foi
 * entregue fica anotado no próprio arquivo pendente, para que uma nova tentativa
 * (retry-leads.php) não duplique o lead no destino que já deu certo.
 */
function tg_deliver_pending(string $path, array $config): bool
{
    $handle = @fopen($path, 'r+b');
    if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
        if (is_resource($handle)) fclose($handle);
        return false;
    }
    $lead = json_decode(stream_get_contents($handle), true);
    $done = false;
    if (is_array($lead) && isset($lead['id'])) {
        $delivered = is_array($lead['delivered'] ?? null) ? $lead['delivered'] : [];
        unset($lead['delivered']);
        $destinations = tg_destinations($config);
        $changed = false;
        foreach ($destinations as $name => $send) {
            if (!empty($delivered[$name])) continue;
            if ($send($lead, $config)) {
                $delivered[$name] = true;
                $changed = true;
            }
        }
        if ($changed) {
            $serialized = json_encode($lead + ['delivered' => $delivered], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($serialized !== false) {
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, $serialized);
                fflush($handle);
            }
        }
        $done = array_diff_key($destinations, array_filter($delivered)) === [] &&
            rename($path, tg_private_dir() . '/archive/' . basename($path));
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return $done;
}
