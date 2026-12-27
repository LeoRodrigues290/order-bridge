<?php

namespace App\Enums;

enum FailureCause: string
{
    case WrongTotal = 'wrong_total';
    case UnknownProduct = 'unknown_product';
    case UnsupportedCurrency = 'unsupported_currency';
    case InvalidCustomer = 'invalid_customer';
    case ErpAccess = 'erp_access';
    case Other = 'other';
}
