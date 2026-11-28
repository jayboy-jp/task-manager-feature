<?php

declare(strict_types=1);

namespace App\Config;

/** Value of APP_ENV. */
enum Environment: string
{
    case Local = 'local';
    case Testing = 'testing';
    case Production = 'production';
}
