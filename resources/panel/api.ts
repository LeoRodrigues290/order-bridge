/** The live demo is not at the root of its domain. */
export const BASE_PATH: string = import.meta.env.VITE_BASE_PATH ?? '';

export type Group = 'stopped' | 'moving' | 'delivered';
export type Status = 'pending' | 'delivered' | 'failed' | 'needs_check';
export type Outcome = 'delivered' | 'unavailable' | 'refused' | 'not_found' | 'repeated' | 'unclear';

export interface User {
    name: string;
    email: string;
    role: 'viewer' | 'operator';
}

export interface OrderSummary {
    number: string;
    status: Status;
    erp_number: string | null;
    received_at: string;
    customer: string;
    currency: string;
    total_cents: number;
    last_message: string | null;
}

export interface Attempt {
    id: number;
    type: 'send' | 'check';
    outcome: Outcome | null;
    message: string | null;
    http_status: number | null;
    at: string;
}

export interface Suggestion {
    id: number;
    model: string;
    explanation: string;
    changes: { field: string; from: string | number; to: string | number }[];
}

export interface HistoryEvent {
    id: number;
    after_attempt: number | null;
    action: 'suggestion_approved' | 'suggestion_rejected' | 'order_retried';
    by: string;
    details: Record<string, { from: string | number; to: string | number }>;
    at: string;
}

export interface Order extends OrderSummary {
    items: { sku: string; quantity: number; unit_price_cents: number }[];
    attempts: Attempt[];
    suggestion: Suggestion | null;
    history: HistoryEvent[];
}

export interface OrderPage {
    orders: OrderSummary[];
    next_page: number | null;
    counts: Record<Group, number>;
}

export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
    ) {
        super(message);
    }
}

function csrfToken(): string {
    const cookie = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='));
    return decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '');
}

function errorMessage(status: number, message?: string): string {
    if (status === 419) return 'This page is too old. Reload it and try again.';
    if (status === 429) return 'Too many tries. Wait one minute.';
    return status >= 500 || !message ? 'The server had a problem. Try again in a moment.' : message;
}

export async function api<T>(method: 'GET' | 'POST' | 'DELETE', path: string, body?: unknown): Promise<T> {
    let response: Response;

    try {
        response = await fetch(`/api${path}`, {
            method,
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
                ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
    } catch {
        throw new ApiError('Could not reach the server. Check your connection.', 0);
    }

    if (response.status === 204) {
        return undefined as T;
    }

    const data = await response.json().catch(() => null);

    if (!response.ok) {
        // The session ended while the panel was open. The first check of the session handles its own 401.
        if (response.status === 401 && path !== '/session') {
            window.location.assign(`${BASE_PATH}/login`);
        }
        throw new ApiError(errorMessage(response.status, data?.message), response.status);
    }

    return data as T;
}
