<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/lead-lib.php';
$config = tg_config();
if ($config === null || !tg_prepare_storage()) exit(1);
foreach (array_slice(glob(tg_private_dir() . '/pending/*.json') ?: [], 0, 50) as $path) {
    tg_deliver_pending($path, $config);
}
