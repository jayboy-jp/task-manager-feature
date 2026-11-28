<?php

declare(strict_types=1);

namespace App\Domain;

/** Audited events. The value is stored in audit_logs.action. */
enum AuditAction: string
{
    case UserRoleChanged = 'user.role_changed';
    case UserDeactivated = 'user.deactivated';
    case UserReactivated = 'user.reactivated';
    case UserRenamed = 'user.renamed';
    case TaskCreated = 'task.created';
    case TaskUpdated = 'task.updated';
    case TaskDeleted = 'task.deleted';
    case PasswordReset = 'auth.password_reset';
    case LoginLockout = 'auth.login_lockout';
    case RefreshReuseDetected = 'auth.refresh_reuse_detected';
}
