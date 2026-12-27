<?php

namespace App\Enums;

enum OrderStatus: string
{
    /** Waiting for the next step: send the order, or ask the ERP if it has the order. */
    case Pending = 'pending';

    case Delivered = 'delivered';

    /** The ERP did not create the order. */
    case Failed = 'failed';

    /** The service could not find out if the ERP has the order, or the ERP has it twice. A person must look. */
    case NeedsCheck = 'needs_check';
}
