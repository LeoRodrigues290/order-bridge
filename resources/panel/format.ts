import type { Attempt, Order } from './api';

export function money(cents: number, currency: string): string {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency }).format(cents / 100);
}

export function time(iso: string): string {
    const date = new Date(iso);
    const today = date.toDateString() === new Date().toDateString();
    return new Intl.DateTimeFormat('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        ...(today ? {} : { month: 'short', day: 'numeric' }),
    }).format(date);
}

export function changedValue(field: string, value: string | number, currency: string): string {
    return field === 'total_cents' ? money(Number(value), currency) : String(value);
}

export function fieldName(field: string): string {
    if (field === 'total_cents') return 'Total';
    if (field === 'currency') return 'Currency';
    const item = /^items\.(\d+)\.sku$/.exec(field);
    return item ? `Product code, item ${Number(item[1]) + 1}` : field;
}

/** What happened, in one sentence, and what a person can do about it. */
export function situation(order: Order): { title: string; help: string } {
    const last = order.attempts.at(-1);

    switch (order.status) {
        case 'delivered':
            return { title: 'The ERP has this order', help: `It is ${order.erp_number} there.` };
        case 'pending':
            if (!last) return { title: 'Ready to go to the ERP', help: 'It leaves in a few seconds.' };
            if (last.outcome === 'unclear')
                return {
                    title: 'The answer was lost',
                    help: 'The ERP may have the order. The service will ask before it sends it again.',
                };
            return { title: 'On its way to the ERP', help: 'The service tries again by itself.' };
        case 'needs_check':
            return last?.outcome === 'repeated'
                ? { title: 'The ERP has this order more than once', help: 'Cancel the extra one in the ERP, then ask again.' }
                : { title: 'Nobody knows if the ERP has this order', help: 'The ERP did not answer. Ask it again when it is back.' };
        case 'failed':
            return last?.outcome === 'refused'
                ? { title: 'The ERP refused this order', help: 'Fix the cause, then send it again.' }
                : { title: 'The ERP did not take this order', help: 'It is not in the ERP. Send it again when the ERP is back.' };
    }
}

export function attemptTitle(attempt: Attempt): string {
    if (attempt.outcome === null) return attempt.type === 'send' ? 'Sending to the ERP' : 'Asking the ERP';
    if (attempt.type === 'check') {
        return {
            delivered: 'Asked the ERP: it has the order',
            not_found: 'Asked the ERP: it does not have the order',
            repeated: 'Asked the ERP: it has the order more than once',
            unavailable: 'Asked the ERP: no answer',
            unclear: 'Asked the ERP: the answer was lost',
            refused: 'Asked the ERP: refused',
        }[attempt.outcome];
    }
    return {
        delivered: 'Sent: the ERP created the order',
        unavailable: 'Sent: the ERP was not available',
        refused: 'Sent: the ERP refused the order',
        unclear: 'Sent: the answer was lost',
        not_found: 'Sent',
        repeated: 'Sent',
    }[attempt.outcome];
}
