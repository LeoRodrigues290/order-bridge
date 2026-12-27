<?php

namespace App\Enums;

enum AuditAction: string
{
    case SuggestionApproved = 'suggestion_approved';
    case SuggestionRejected = 'suggestion_rejected';
    case OrderRetried = 'order_retried';
}
