import type { Attempt, Group, HistoryEvent, Order, OrderSummary, Outcome, Suggestion, User } from '../resources/panel/api';

/**
 * A small copy of the API, for the page on GitHub Pages. It follows the rules of the real service in app/,
 * but the orders, the ERP and the time that it takes are simulated.
 */

const ERP_DELAY = 1500;
const CHECK_DELAY = 30_000;
const GROUPS: Record<Group, Order['status'][]> = {
    stopped: ['failed', 'needs_check'],
    moving: ['pending'],
    delivered: ['delivered'],
};
const USERS: Record<string, User> = {
    'operator@example.com': { name: 'Olivia Reed', email: 'operator@example.com', role: 'operator' },
    'viewer@example.com': { name: 'Victor Hale', email: 'viewer@example.com', role: 'viewer' },
};

let user: User | null = USERS['operator@example.com']!;
let lastId = 0;
let lastErpNumber = 0;
const orders: Order[] = [];

const minutesAgo = (minutes: number) => new Date(Date.now() - minutes * 60_000).toISOString();

function addAttempt(order: Order, type: Attempt['type'], outcome: Outcome, message: string, httpStatus: number, at = minutesAgo(0)) {
    order.attempts.push({ id: ++lastId, type, outcome, message, http_status: httpStatus, at });
    order.last_message = message;
}

/** The same checks as simulators/erp.php. */
function send(order: Order, at?: string) {
    const sum = order.items.reduce((total, item) => total + item.quantity * item.unit_price_cents, 0);
    const unknown = order.items.find((item) => item.sku !== item.sku.toUpperCase());

    if (sum !== order.total_cents || unknown) {
        const message = unknown
            ? `Unknown product ${unknown.sku}. Did you mean ${unknown.sku.toUpperCase()}?`
            : `The total is ${order.total_cents}, but the items add up to ${sum}.`;
        addAttempt(order, 'send', 'refused', message, 422, at);
        order.status = 'failed';
        return;
    }

    addAttempt(order, 'send', 'delivered', 'The ERP created the order.', 201, at);
    order.erp_number = `ERP-${++lastErpNumber}`;
    order.status = 'delivered';
}

function check(order: Order) {
    addAttempt(order, 'check', 'delivered', 'The ERP already had the order.', 200);
    order.erp_number = `ERP-${++lastErpNumber}`;
    order.status = 'delivered';
}

function receive(number: string, customer: string, price: number, minutes: number, options: { sku?: string; total?: number } = {}): Order {
    const order: Order = {
        number,
        status: 'pending',
        erp_number: null,
        received_at: minutesAgo(minutes),
        customer,
        currency: 'USD',
        total_cents: options.total ?? price * 2,
        last_message: null,
        items: [{ sku: options.sku ?? 'CABLE-1M', quantity: 2, unit_price_cents: price }],
        attempts: [],
        suggestion: null,
        history: [],
    };
    orders.unshift(order);
    return order;
}

function addOrders() {
    send(receive('W-1001', 'Nora Lind', 4990, 58), minutesAgo(58));
    send(receive('W-1002', 'Marcus Webb', 12900, 51), minutesAgo(51));
    send(receive('W-1003', 'Priya Shah', 2350, 44), minutesAgo(44));
    send(receive('W-1004', 'Tom Becker', 7800, 37), minutesAgo(37));
    send(receive('W-1005', 'Grace Osei', 4990, 26, { sku: 'cable-2m' }), minutesAgo(26));

    const twice = receive('W-1006', 'Hugo Marsh', 3100, 19);
    addAttempt(twice, 'send', 'unclear', 'Simulated error after the work was done.', 500, minutesAgo(19));
    addAttempt(twice, 'check', 'repeated', 'The ERP has the order 2 times: ERP-5, ERP-6.', 200, minutesAgo(18));
    twice.status = 'needs_check';
    lastErpNumber += 2;

    const wrongTotal = receive('W-1007', 'Daniel Cho', 6450, 8, { total: 1290 });
    send(wrongTotal, minutesAgo(8));
    wrongTotal.suggestion = {
        id: ++lastId,
        model: 'example, no AI is connected',
        explanation: 'The total does not match the items. The items add up to $129.00.',
        changes: [{ field: 'total_cents', from: 1290, to: 12900 }],
    };

    const lost = receive('W-1008', 'Lena Fischer', 5400, 0);
    addAttempt(lost, 'send', 'unclear', 'Simulated error after the work was done.', 500);
    setTimeout(() => check(lost), CHECK_DELAY);
}

function log(order: Order, action: HistoryEvent['action'], details: HistoryEvent['details'] = {}) {
    order.history.push({
        id: ++lastId,
        after_attempt: order.attempts.at(-1)?.id ?? null,
        action,
        by: user!.name,
        details,
        at: minutesAgo(0),
    });
}

/** If the ERP may have the order, the next step is a question, never a new delivery. */
function tryAgain(order: Order) {
    const mayBeInErp = order.status === 'needs_check';
    order.status = 'pending';
    order.suggestion = null;
    // For the demo, someone canceled the extra order in the ERP before this question.
    setTimeout(() => (mayBeInErp ? check(order) : send(order)), ERP_DELAY);
}

function approve(order: Order, suggestion: Suggestion) {
    log(order, 'suggestion_approved', Object.fromEntries(suggestion.changes.map(({ field, from, to }) => [field, { from, to }])));
    for (const { field, to } of suggestion.changes) {
        if (field === 'total_cents') order.total_cents = Number(to);
    }
    tryAgain(order);
}

const json = (body: unknown, status = 200) => Response.json(body, { status });
const error = (status: number, message: string) => json({ message }, status);

function handle(method: string, url: URL, body: unknown): Response {
    const path = url.pathname.replace(/^\/api/, '');

    if (path === '/session' && method === 'POST') {
        const { email, password } = body as { email: string; password: string };
        const found = USERS[email];
        if (!found || password !== 'demo-password') return error(422, 'The email or the password is wrong.');
        user = found;
        return new Response(null, { status: 204 });
    }

    if (!user) return error(401, 'Unauthenticated.');
    if (path === '/session' && method === 'GET') return json(user);
    if (path === '/session') {
        user = null;
        return new Response(null, { status: 204 });
    }

    if (path === '/orders') {
        const group = url.searchParams.get('group') as Group;
        const search = (url.searchParams.get('search') ?? '').toLowerCase();
        const found: OrderSummary[] = orders.filter(
            (order) => GROUPS[group].includes(order.status) && order.number.toLowerCase().startsWith(search),
        );
        const count = (id: Group) => orders.filter((order) => GROUPS[id].includes(order.status)).length;
        return json({
            orders: found,
            next_page: null,
            counts: { stopped: count('stopped'), moving: count('moving'), delivered: count('delivered') },
        });
    }

    const [, number, ...action] = path.split('/').filter(Boolean).map(decodeURIComponent);
    const order = orders.find((candidate) => candidate.number === number);
    if (!order) return error(404, 'Not found.');
    if (method === 'GET') return json(order);
    if (user.role !== 'operator') return error(403, 'This action is unauthorized.');
    if (!GROUPS.stopped.includes(order.status)) return error(409, 'This order already changed.');

    if (action[0] === 'retry') {
        log(order, 'order_retried');
        tryAgain(order);
        return json(order);
    }

    if (!order.suggestion) return error(409, 'Someone already decided about this suggestion.');
    if (action[2] === 'approve') {
        approve(order, order.suggestion);
    } else {
        log(order, 'suggestion_rejected');
        order.suggestion = null;
    }
    return json(order);
}

export function startServer() {
    addOrders();

    const realFetch = window.fetch;
    window.fetch = async (input, init) => {
        const url = new URL(input instanceof Request ? input.url : input, window.location.origin);
        if (!url.pathname.startsWith('/api/')) return realFetch(input, init);
        await new Promise((resolve) => setTimeout(resolve, 120));
        return handle(init?.method ?? 'GET', url, init?.body ? JSON.parse(String(init.body)) : null);
    };
}
