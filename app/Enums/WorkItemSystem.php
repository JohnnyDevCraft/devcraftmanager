<?php

namespace App\Enums;

enum WorkItemSystem: string
{
    case AdHoc = 'AdHoc';
    case ADO = 'ADO';
    case Jira = 'Jira';
    case Trello = 'Trello';
    case CustomUrl = 'CustomUrl';
}
