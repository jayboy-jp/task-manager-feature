<?php

declare(strict_types=1);

// Merges the PHP-DI definitions of every module (config/container/*.php, one file per module so parallel work
// never edits the same lines). Later files win on a duplicate key; the glob is sorted, so the order is stable.
$definitions = [];
foreach (glob(__DIR__ . '/container/*.php') ?: [] as $file) {
    $definitions = array_merge($definitions, require $file);
}

return $definitions;
