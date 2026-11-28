<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Every rate limit the API applies. The value is the `bucket` column of
 * `rate_limits`, so renaming a case orphans its counters (harmless, they expire).
 */
enum RateLimitPolicy: string
{
    case LoginIpEmail = 'login_ip_email';
    case LoginIp = 'login_ip';
    case RegisterIp = 'register_ip';
    case ForgotIp = 'forgot_ip';
    case ForgotEmail = 'forgot_email';
    case PasswordChangeUser = 'password_change_user';
    case AiUser = 'ai_user';
    case Global = 'global';
}
