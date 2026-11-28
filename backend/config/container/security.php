<?php

declare(strict_types=1);

use App\Domain\Role;
use App\Http\Middleware\RateLimitMiddleware;
use App\Http\Middleware\RateLimitSubject;
use App\Http\Middleware\RequireRoleMiddleware;
use App\Security\RateLimitPolicy;

use function DI\autowire;

// Security module definitions (merged by config/container.php): the named middleware instances that
// route files reference with ->add('middleware.…'). Everything else here (JwtService, PasswordHasher,
// RateLimiter, the repositories, AuditLogger) is autowired.
return [
    'middleware.role.admin' => autowire(RequireRoleMiddleware::class)
        ->constructorParameter('role', Role::Admin),

    // One counter per user, or per address before authentication.
    'middleware.rate_limit.global' => autowire(RateLimitMiddleware::class)
        ->constructorParameter('policy', RateLimitPolicy::Global)
        ->constructorParameter('subject', RateLimitSubject::UserOrIp),

    'middleware.rate_limit.register' => autowire(RateLimitMiddleware::class)
        ->constructorParameter('policy', RateLimitPolicy::RegisterIp)
        ->constructorParameter('subject', RateLimitSubject::Ip),

    // The AI endpoints cost money: limited per user, after authentication.
    'middleware.rate_limit.ai' => autowire(RateLimitMiddleware::class)
        ->constructorParameter('policy', RateLimitPolicy::AiUser)
        ->constructorParameter('subject', RateLimitSubject::User),
];
