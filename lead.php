<?php
declare(strict_types=1);

require dirname(__DIR__) . '/topgreen-leads-private/lead-lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') tg_response(405, ['ok' => false]);
if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== 'https://topgreenseg.com.br') {
    tg_response(403, ['ok' => false]);
}
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0 ||
    (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) tg_response(415, ['ok' => false]);

$raw = file_get_contents('php://input', false, null, 0, 8193);
if ($raw === false || strlen($raw) > 8192) tg_response(413, ['ok' => false]);
$data = json_decode($raw, true);
if (!is_array($data)) tg_response(400, ['ok' => false]);
if (!empty($data['website'])) tg_response(200, ['ok' => true]);

$id = tg_clean_string($data['submission_id'] ?? null, 36);
$name = tg_clean_string($data['nome'] ?? null, 120);
$phone = is_string($data['whats'] ?? null) ? preg_replace('/\D/', '', $data['whats']) : '';
$brand = tg_clean_string($data['marca'] ?? null, 60);
$model = tg_clean_string($data['modelo'] ?? null, 80);
$year = filter_var($data['ano'] ?? null, FILTER_VALIDATE_INT);
if (!preg_match('/^[a-f0-9-]{36}$/', $id) || strlen($name) < 2 ||
    !preg_match('/^\d{10,11}$/', $phone) ||
    !in_array($brand, ['Honda', 'Yamaha', 'Suzuki', 'Shineray', 'Haojue', 'Dafra', 'Outra'], true) ||
    $model === '' || $year === false || $year < 2000 || $year > 2027) {
    tg_response(400, ['ok' => false]);
}

$config = tg_config();
if ($config === null || !tg_prepare_storage()) tg_response(503, ['ok' => false]);
$lead = [
    'id' => $id,
    'received_at' => gmdate('c'),
    'nome' => $name,
    'whats' => $phone,
    'marca' => $brand,
    'modelo' => $model,
    'ano' => $year,
    'utm_source' => tg_clean_string($data['utm_source'] ?? null, 150),
    'utm_medium' => tg_clean_string($data['utm_medium'] ?? null, 150),
    'utm_campaign' => tg_clean_string($data['utm_campaign'] ?? null, 150),
    'utm_content' => tg_clean_string($data['utm_content'] ?? null, 150),
    'utm_term' => tg_clean_string($data['utm_term'] ?? null, 150),
    'gclid' => tg_clean_string($data['gclid'] ?? null, 255),
    'page_url' => tg_clean_page_url($data['page_url'] ?? null),
];

$pending = tg_private_dir() . '/pending/' . $id . '.json';
$archived = tg_private_dir() . '/archive/' . $id . '.json';
if (!is_file($pending) && !is_file($archived)) {
    $handle = @fopen($pending, 'x');
    if ($handle === false) tg_response(503, ['ok' => false]);
    chmod($pending, 0600);
    $serialized = json_encode($lead, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $written = $serialized !== false && fwrite($handle, $serialized) === strlen($serialized);
    fclose($handle);
    if (!$written) {
        @unlink($pending);
        tg_response(503, ['ok' => false]);
    }
}

$delivered = is_file($archived) || tg_deliver_pending($pending, $config);
tg_response($delivered ? 200 : 202, ['ok' => true, 'saved' => true, 'delivered' => $delivered]);
