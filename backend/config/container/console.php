<?php

declare(strict_types=1);

use function DI\string;

// Console definitions. Commands are discovered, not listed: every `*Command` class in this directory that
// carries #[AsCommand] is registered lazily by App\Console\ConsoleApplicationFactory, so adding a command
// is adding one file.
return [
    'console.command_dir' => string('{app.base_path}/src/Console'),
];
