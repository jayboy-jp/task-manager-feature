<?php

declare(strict_types=1);

namespace App\Domain;

/** Fixed task categories (the API never accepts free text). */
enum TaskCategory: string
{
    case Work = 'work';
    case Personal = 'personal';
    case Study = 'study';
    case Health = 'health';
    case Finance = 'finance';
    case Home = 'home';
    case Other = 'other';
}
