<?php

namespace App\Domains\Audit;

enum AuditEvent: string
{
    case ConfidentialSubmission = 'CONFIDENTIAL_REPORT_SUBMITTED';
    case OwnReportHistory = 'OWN_REPORT_HISTORY_VIEWED';
    case Login = 'LOGIN_SUCCEEDED';
    case Logout = 'LOGOUT';
    case RoleChanged = 'ROLE_CHANGED';
    case PasswordChanged = 'PASSWORD_CHANGED';
    case ActivationIssued = 'ACTIVATION_ISSUED';
    case Activated = 'ACCOUNT_ACTIVATED';
    case PasswordReset = 'PASSWORD_RESET';
    case StudentDashboard = 'STUDENT_DASHBOARD_VIEWED';

    public function table(): string
    {
        return match ($this) {
            self::Login,self::Logout => 'audit.activity_t',
            self::StudentDashboard,self::OwnReportHistory => 'audit.sensitive_access_t',
            default => 'audit.change_t',
        };
    }

    public function resource(): string
    {
        return match ($this) {
            self::Login,self::Logout => 'SESSION',
            self::StudentDashboard => 'STUDENT_DASHBOARD',
            self::OwnReportHistory,self::ConfidentialSubmission => 'CONFIDENTIAL_REPORT',
            self::RoleChanged => 'ROLE_ASSIGNMENT',
            default => 'ACCOUNT',
        };
    }
}
