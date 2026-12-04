<?php

namespace App\Enums;

enum FeatureDocType: string
{
    case WorkItemDossier = 'WorkItemDossier';
    case PRDossier = 'PRDossier';
    case Communication = 'Communication';
    case Spec = 'Spec';
    case Research = 'Research';
    case Tasks = 'Tasks';
    case Analysis = 'Analysis';
    case Issues = 'Issues';
    case Results = 'Results';
    case Attachment = 'Attachment';
}
