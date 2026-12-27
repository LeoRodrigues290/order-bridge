<?php

namespace App\Enums;

enum OrderStatus: string
{
    /** Waiting for the first attempt or for the next one. */
    case Pending = 'pending';

    case Delivered = 'delivered';

    /** The ERP did not create the order. */
    case Failed = 'failed';

    /** Nobody knows if the ERP created the order. Sending it again could create it twice. */
    case NeedsCheck = 'needs_check';
}
