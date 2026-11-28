<?php

declare(strict_types=1);

use App\Ai\AiProviderFactory;
use App\Ai\AiProviderSelection;

use function DI\factory;

// PHP-DI definitions of this module (merged by config/container.php).
// Autowiring covers every concrete class; the provider selection depends on configuration, so it is built here.
return [
    AiProviderSelection::class => factory(static fn (AiProviderFactory $providers): AiProviderSelection => $providers->select()),
];
