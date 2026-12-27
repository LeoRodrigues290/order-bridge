<?php

namespace App\Enums;

enum DeliveryOutcome: string
{
    case Delivered = 'delivered';

    /** The ERP did not take the order now. It is safe to send it again. */
    case Unavailable = 'unavailable';

    /** The ERP read the order and said no. The same order would get the same answer. */
    case Refused = 'refused';

    /** The ERP does not have the order, so it is safe to send it. */
    case NotFound = 'not_found';

    /** The ERP has the order more than once. */
    case Repeated = 'repeated';

    /** The answer was lost or makes no sense, so the ERP may have created the order. */
    case Unclear = 'unclear';
}
