<?php

namespace App\Enums;

enum AttemptType: string
{
    case Send = 'send';

    /** Ask the ERP if it already has the order. */
    case Check = 'check';
}
