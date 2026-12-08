<?php

/**
 * Dispatch the local schema and release checks for this bundle.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

$suites = ['Native' => 'native.php', 'Unit' => 'unit.php'];
$requested = $argv[1] ?? null;
if ($requested === 'Integration') {
    require __DIR__ . '/integration.php';
    return;
}
if ($requested !== null && !isset($suites[$requested])) {
    throw new RuntimeException("Unsupported test suite: $requested");
}
foreach ($requested === null ? $suites : [$suites[$requested]] as $script) {
    require __DIR__ . '/' . $script;
}
