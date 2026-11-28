<?php

declare(strict_types=1);

use App\Config\AppSettings;
use App\Config\DatabaseSettings;
use App\Config\LogSettings;
use App\Config\MailSettings;
use App\Database\ConnectionFactory;
use App\Database\Migrator;
use App\Logging\LoggerFactory;
use App\Mail\Mailer;
use App\Mail\NullMailer;
use App\Mail\SymfonyMailer;
use App\Support\RequestContext;
use App\Support\SystemClock;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\StreamFactory;

use function DI\autowire;
use function DI\factory;
use function DI\string;

// Foundation definitions: the interfaces and scalar configuration that autowiring cannot guess.
// The settings objects themselves are injected by Bootstrap\ContainerFactory (they hold secrets).
// Entries are shared, so there is one PDO and one RequestContext per request.
return [
    ClockInterface::class => autowire(SystemClock::class),
    ResponseFactoryInterface::class => autowire(ResponseFactory::class),
    StreamFactoryInterface::class => autowire(StreamFactory::class),

    // Created on first use, so a request that never touches the database (404, CORS preflight) never connects.
    PDO::class => factory(static fn (DatabaseSettings $settings): PDO => ConnectionFactory::create($settings)),

    LoggerInterface::class => factory(
        static fn (LogSettings $log, AppSettings $app, RequestContext $context): LoggerInterface => LoggerFactory::create($log, $app, $context),
    ),

    Mailer::class => factory(
        static fn (MailSettings $settings, ContainerInterface $container): Mailer => $settings->isEnabled()
            ? $container->get(SymfonyMailer::class)
            : $container->get(NullMailer::class),
    ),

    Migrator::class => autowire()->constructorParameter('directory', string('{app.base_path}/migrations')),
];
