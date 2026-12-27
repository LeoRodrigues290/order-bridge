import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { Link } from 'react-router';
import { api, ApiError, type Group, type HistoryEvent, type Order } from './api';
import { attemptTitle, changedValue, fieldName, money, situation, time } from './format';

/** The way of the order. The line stops where the order stopped. */
function Journey({ order }: { order: Order }) {
    const sent = order.attempts.filter((attempt) => attempt.type === 'send').length;
    const repeated = order.attempts.at(-1)?.outcome === 'repeated';
    const inErp = { pending: 'Waiting', failed: 'Not there', needs_check: repeated ? 'Repeated' : 'Not sure', delivered: 'Created' }[order.status];

    return (
        <ol className={`journey ${order.status}`}>
            <li>
                <b>Store</b>
                <span>{time(order.received_at)}</span>
            </li>
            <li>
                <b>Order Bridge</b>
                <span>{sent === 0 ? 'Not sent yet' : `Sent ${sent} ${sent === 1 ? 'time' : 'times'}`}</span>
            </li>
            <li>
                <b>ERP</b>
                <span>{order.erp_number ?? inErp}</span>
            </li>
        </ol>
    );
}

interface Step {
    key: string;
    at: string;
    title: string;
    note: string | null;
}

function historyStep(event: HistoryEvent, currency: string): Step {
    const changes = Object.entries(event.details).map(
        ([field, { from, to }]) => `${fieldName(field)}: ${changedValue(field, from, currency)} to ${changedValue(field, to, currency)}`,
    );

    return {
        key: `event-${event.id}`,
        at: event.at,
        title: {
            suggestion_approved: `${event.by} approved a change`,
            suggestion_rejected: `${event.by} rejected the suggestion`,
            order_retried: `${event.by} tried again`,
        }[event.action],
        note: changes.join('. ') || null,
    };
}

function Timeline({ order }: { order: Order }) {
    // What a person did goes after the attempt that they saw, because two steps can have the same second.
    const after = (attempt: number | null) =>
        order.history.filter((event) => event.after_attempt === attempt).map((event) => historyStep(event, order.currency));
    const steps: Step[] = [
        { key: 'received', at: order.received_at, title: 'The store sent the order', note: null },
        ...after(null),
        ...order.attempts.flatMap((attempt) => [
            {
                key: `attempt-${attempt.id}`,
                at: attempt.at,
                title: attemptTitle(attempt),
                note: attempt.outcome === 'delivered' || attempt.outcome === 'not_found' ? null : attempt.message,
            },
            ...after(attempt.id),
        ]),
    ];

    return (
        <section className="timeline">
            <h2>What happened</h2>
            <ol>
                {steps.map((step) => (
                    <li key={step.key}>
                        <time dateTime={step.at}>{time(step.at)}</time>
                        <span>{step.title}</span>
                        {step.note && <span className="note">{step.note}</span>}
                    </li>
                ))}
            </ol>
        </section>
    );
}

export function OrderDetail({ number, group, canAct }: { number: string; group: Group; canAct: boolean }) {
    const queryClient = useQueryClient();
    const key = ['order', number];
    const query = useQuery({
        queryKey: key,
        queryFn: () => api<Order>('GET', `/orders/${encodeURIComponent(number)}`),
        refetchInterval: 3000,
    });
    const action = useMutation({
        mutationFn: (path: string) => api<Order>('POST', `/orders/${encodeURIComponent(number)}/${path}`),
        onSuccess: (order) => queryClient.setQueryData(key, order),
        // After an error too: someone else may have changed the order.
        onSettled: () => queryClient.invalidateQueries(),
    });
    const back = (
        <Link className="back" to={`/orders?group=${group}`}>
            <ArrowLeft aria-hidden="true" /> All orders
        </Link>
    );

    if (query.isPending) {
        return (
            <article className="detail">
                {back}
                <div className="skeleton" aria-label="Loading the order" />
            </article>
        );
    }

    if (query.error && !query.data) {
        return (
            <article className="detail">
                {back}
                <p className="notice danger" role="alert">
                    {query.error instanceof ApiError && query.error.status === 404 ? `There is no order ${number}.` : query.error.message}
                </p>
            </article>
        );
    }

    const order = query.data;
    const { title, help } = situation(order);
    const stopped = order.status === 'failed' || order.status === 'needs_check';
    const { suggestion } = order;
    const hasChange = suggestion !== null && suggestion.changes.length > 0;
    const last = order.attempts.at(-1);

    return (
        <article className="detail">
            {back}
            <header>
                <h1>{order.number}</h1>
                <p>
                    {order.customer} <strong>{money(order.total_cents, order.currency)}</strong>
                </p>
            </header>

            <Journey order={order} />

            <section className="situation">
                <h2>{title}</h2>
                {stopped && last?.message && (
                    <blockquote className={last.outcome === 'refused' ? 'erp-words' : undefined}>
                        {last.message}
                        {last.http_status !== null && last.http_status >= 400 && <small> HTTP {last.http_status}</small>}
                    </blockquote>
                )}
                {!hasChange && <p>{help}</p>}

                {suggestion && (
                    <div className="suggestion">
                        <h3>{hasChange ? 'Suggested change' : 'Possible cause'}</h3>
                        {suggestion.changes.map(({ field, from, to }) => (
                            <p className="change" key={field}>
                                <span>{fieldName(field)}</span>
                                <s>{changedValue(field, from, order.currency)}</s>
                                <ArrowRight aria-label="to" />
                                <strong>{changedValue(field, to, order.currency)}</strong>
                            </p>
                        ))}
                        <p>{suggestion.explanation}</p>
                        <p>
                            <small>AI suggestion ({suggestion.model}). Check it before you approve.</small>
                        </p>
                    </div>
                )}

                {action.error && (
                    <p className="notice danger" role="alert">
                        {action.error.message}
                    </p>
                )}
                {stopped && canAct && (
                    <div className="actions">
                        {hasChange ? (
                            <>
                                <button className="button primary" disabled={action.isPending} onClick={() => action.mutate(`suggestions/${suggestion.id}/approve`)}>
                                    {action.isPending ? 'Saving…' : 'Approve and send'}
                                </button>
                                <button className="button" disabled={action.isPending} onClick={() => action.mutate(`suggestions/${suggestion.id}/reject`)}>
                                    Reject
                                </button>
                            </>
                        ) : (
                            <button className="button primary" disabled={action.isPending} onClick={() => action.mutate('retry')}>
                                {action.isPending ? 'Saving…' : order.status === 'needs_check' ? 'Ask the ERP again' : 'Send again'}
                            </button>
                        )}
                    </div>
                )}
                {stopped && !canAct && <p className="read-only">You can see this order. An operator can send it again.</p>}
            </section>

            <div className="more">
                <Timeline order={order} />
                <section className="items">
                    <h2>Items</h2>
                    <table>
                        <thead className="sr-only">
                            <tr>
                                <th>Product</th>
                                <th>Quantity</th>
                                <th>Price</th>
                            </tr>
                        </thead>
                        <tbody>
                            {order.items.map((item, index) => (
                                <tr key={index}>
                                    <td>{item.sku}</td>
                                    <td>
                                        {item.quantity} × {money(item.unit_price_cents, order.currency)}
                                    </td>
                                    <td>{money(item.quantity * item.unit_price_cents, order.currency)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
            </div>
        </article>
    );
}
