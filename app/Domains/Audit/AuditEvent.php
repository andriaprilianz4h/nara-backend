<?php

namespace App\Domains\Audit;

enum AuditEvent: string
{
    case StoryCreated = 'STORY_CREATED';
    case StoryViewed = 'STORY_VIEWED';
    case ConsultationRequested = 'CONSULTATION_REQUESTED';
    case ConsultationCancelled = 'CONSULTATION_CANCELLED';
    case ConfidentialSubmission = 'CONFIDENTIAL_REPORT_SUBMITTED';
    case OwnReportHistory = 'OWN_REPORT_HISTORY_VIEWED';
    case OwnReportDetail = 'OWN_REPORT_DETAIL_VIEWED';
    case Login = 'LOGIN_SUCCEEDED';
    case Logout = 'LOGOUT';
    case RoleChanged = 'ROLE_CHANGED';
    case PasswordChanged = 'PASSWORD_CHANGED';
    case ActivationIssued = 'ACTIVATION_ISSUED';
    case Activated = 'ACCOUNT_ACTIVATED';
    case PasswordReset = 'PASSWORD_RESET';
    case StudentDashboard = 'STUDENT_DASHBOARD_VIEWED';
    case HandlingTeamChanged = 'HANDLING_TEAM_CHANGED';
    case RoutingRuleChanged = 'ROUTING_RULE_CHANGED';
    case ReportingDisabled = 'REPORTING_DISABLED';

    public function table(): string
    {
        return match ($this) {
            self::Login,self::Logout => 'audit.activity_t',
            self::StudentDashboard,self::OwnReportHistory,self::OwnReportDetail,self::StoryViewed => 'audit.sensitive_access_t',
            default => 'audit.change_t',
        };
    }

    public function resource(): string
    {
        return match ($this) {
            self::Login,self::Logout => 'SESSION',
            self::StudentDashboard => 'STUDENT_DASHBOARD',
            self::OwnReportHistory,self::OwnReportDetail,self::ConfidentialSubmission => 'CONFIDENTIAL_REPORT',
            self::StoryCreated,self::StoryViewed => 'STORY',
            self::ConsultationRequested,self::ConsultationCancelled => 'CONSULTATION',
            self::RoleChanged => 'ROLE_ASSIGNMENT',
            self::HandlingTeamChanged => 'HANDLING_TEAM',
            self::RoutingRuleChanged => 'REPORT_ROUTING',
            self::ReportingDisabled => 'REPORTING_CONFIGURATION',
            default => 'ACCOUNT',
        };
    }
}
