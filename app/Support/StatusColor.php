<?php

namespace App\Support;

use App\Enums\DirectiveStatus;
use App\Enums\FeatureStatus;
use App\Enums\InstallationStatus;
use App\Enums\WorkItemStatus;

/**
 * Maps domain statuses to Flux badge colors.
 */
class StatusColor
{
    public static function feature(FeatureStatus $status): string
    {
        return match ($status) {
            FeatureStatus::Discovery => 'zinc',
            FeatureStatus::Clarification => 'purple',
            FeatureStatus::Research => 'indigo',
            FeatureStatus::Planning => 'blue',
            FeatureStatus::Analysis => 'cyan',
            FeatureStatus::Implementation => 'amber',
            FeatureStatus::Approval => 'lime',
            FeatureStatus::Complete => 'green',
            FeatureStatus::Canceled => 'zinc',
            FeatureStatus::Blocked => 'red',
        };
    }

    public static function workItem(WorkItemStatus $status): string
    {
        return match ($status) {
            WorkItemStatus::Unapproved => 'zinc',
            WorkItemStatus::Ready => 'blue',
            WorkItemStatus::InProgress => 'amber',
            WorkItemStatus::Blocked => 'red',
            WorkItemStatus::Complete => 'green',
            WorkItemStatus::Canceled => 'zinc',
        };
    }

    public static function directive(DirectiveStatus $status): string
    {
        return match ($status) {
            DirectiveStatus::Pending => 'zinc',
            DirectiveStatus::Acknowledged => 'blue',
            DirectiveStatus::InProgress => 'amber',
            DirectiveStatus::Completed => 'green',
            DirectiveStatus::Failed => 'red',
            DirectiveStatus::Rejected => 'red',
            DirectiveStatus::Canceled => 'zinc',
            DirectiveStatus::Expired => 'orange',
        };
    }

    public static function installation(InstallationStatus $status): string
    {
        return match ($status) {
            InstallationStatus::Online => 'green',
            InstallationStatus::Stale => 'amber',
            InstallationStatus::Offline => 'red',
            InstallationStatus::Disabled => 'zinc',
            InstallationStatus::Disconnected => 'zinc',
        };
    }
}
