<?php

namespace App\Enums;

enum DirectiveType: string
{
    case MarkWorkItemReady = 'MarkWorkItemReady';
    case RerunWorkItemInit = 'RerunWorkItemInit';
    case RunFeature = 'RunFeature';
    case MoveFeature = 'MoveFeature';
    case UnblockFeature = 'UnblockFeature';
    case ReturnFeature = 'ReturnFeature';
    case CompleteFeature = 'CompleteFeature';
    case AddFeatureComment = 'AddFeatureComment';
    case ProvideInstructions = 'ProvideInstructions';
    case DismissWorkItemError = 'DismissWorkItemError';

    public function requiresWorkItem(): bool
    {
        return in_array($this, [
            self::MarkWorkItemReady,
            self::RerunWorkItemInit,
            self::DismissWorkItemError,
        ], true);
    }

    public function requiresFeature(): bool
    {
        return in_array($this, [
            self::RunFeature,
            self::MoveFeature,
            self::UnblockFeature,
            self::ReturnFeature,
            self::CompleteFeature,
            self::AddFeatureComment,
        ], true);
    }

    public function requiresTargetStatus(): bool
    {
        return $this === self::MoveFeature || $this === self::ReturnFeature;
    }

    public function requiresInstructions(): bool
    {
        return $this === self::AddFeatureComment || $this === self::ProvideInstructions;
    }
}
