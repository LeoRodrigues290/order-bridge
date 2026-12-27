<?php

namespace App\Enums;

enum Role: string
{
    /** Can see orders. */
    case Viewer = 'viewer';

    /** Can also send orders again and decide about suggestions. */
    case Operator = 'operator';
}
