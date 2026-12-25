<?php

namespace App\Enums;

/**
 * The product change a notification email reports.
 */
enum ProductOperation: string
{
    case Created = 'created';
    case Updated = 'updated';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
