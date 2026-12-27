import { keepPreviousData, useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { CircleCheck, CircleX, LogOut, RefreshCw, Search, TriangleAlert } from 'lucide-react';
import { useDeferredValue, useEffect, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { api, type Group, type OrderPage, type OrderSummary, type User } from './api';
import { money, time } from './format';
import { Mark } from './Mark';
import { OrderDetail } from './OrderDetail';

const GROUPS: { id: Group; label: string; empty: string }[] = [
    { id: 'stopped', label: 'Stopped', empty: 'No order needs you. When the ERP refuses one, it shows up here.' },
    { id: 'moving', label: 'On the way', empty: 'Nothing is waiting. New orders pass here for a few seconds.' },
    { id: 'delivered', label: 'Delivered', empty: 'No order got to the ERP yet.' },
];

function StatusIcon({ status }: { status: OrderSummary['status'] }) {
    switch (status) {
        case 'failed':
            return <CircleX className="icon danger" aria-label="Failed" />;
        case 'needs_check':
            return <TriangleAlert className="icon warning" aria-label="Needs a check" />;
        case 'delivered':
            return <CircleCheck className="icon good" aria-label="Delivered" />;
        case 'pending':
            return <RefreshCw className="icon" aria-label="On the way" />;
    }
}

export function Orders({ user }: { user: User }) {
    const { number } = useParams();
    const [params] = useSearchParams();
    const group = GROUPS.find(({ id }) => id === params.get('group')) ?? GROUPS[0]!;
    const [search, setSearch] = useState('');
    const term = useDeferredValue(search.trim());
    const navigate = useNavigate();
    const queryClient = useQueryClient();

    const list = useInfiniteQuery({
        queryKey: ['orders', group.id, term],
        queryFn: ({ pageParam }) =>
            api<OrderPage>('GET', `/orders?group=${group.id}&page=${pageParam}&search=${encodeURIComponent(term)}`),
        initialPageParam: 1,
        getNextPageParam: (page) => page.next_page,
        refetchInterval: 3000,
        placeholderData: keepPreviousData,
    });
    const orders = list.data?.pages.flatMap((page) => page.orders) ?? [];
    const counts = list.data?.pages[0]?.counts;
    const first = list.isPlaceholderData ? undefined : orders[0]?.number;

    // On a wide screen there is room for both, so open the first order.
    useEffect(() => {
        if (!number && first && window.matchMedia('(min-width: 900px)').matches) {
            navigate(`/orders/${first}?group=${group.id}`, { replace: true });
        }
    }, [number, first, group.id, navigate]);

    const logout = useMutation({
        mutationFn: () => api('DELETE', '/session'),
        onSuccess: () => {
            queryClient.clear();
            navigate('/login', { replace: true });
        },
    });

    return (
        <div className={number ? 'shell has-order' : 'shell'}>
            <header>
                <div className="bar">
                    <Mark />
                    <span className="who">
                        {user.name}
                        {user.role === 'viewer' && ' (can only see)'}
                    </span>
                    <button className="sign-out" onClick={() => logout.mutate()} disabled={logout.isPending}>
                        <LogOut aria-hidden="true" /> Sign out
                    </button>
                </div>
                <nav aria-label="Orders by status">
                    {GROUPS.map(({ id, label }) => (
                        <Link key={id} to={`/orders?group=${id}`} aria-current={id === group.id ? 'page' : undefined}>
                            <strong>{counts?.[id] ?? '–'}</strong> {label}
                        </Link>
                    ))}
                </nav>
            </header>

            <main className="sheet">
                <section className="list" aria-label={group.label}>
                    <label className="search">
                        <Search aria-hidden="true" />
                        <input
                            type="search"
                            placeholder="Find an order number"
                            aria-label="Find an order number"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </label>

                    {list.error && (
                        <p className="notice danger" role="alert">
                            {list.error.message}
                        </p>
                    )}
                    {list.isPending && <div className="skeleton" aria-label="Loading orders" />}
                    {list.isSuccess && orders.length === 0 && (
                        <p className="empty">{term ? `No order in this list starts with “${term}”.` : group.empty}</p>
                    )}

                    <ul>
                        {orders.map((order) => (
                            <li key={order.number}>
                                <Link
                                    to={`/orders/${order.number}?group=${group.id}`}
                                    aria-current={order.number === number ? 'true' : undefined}
                                >
                                    <StatusIcon status={order.status} />
                                    <span className="number">{order.number}</span>
                                    <span className="total">{money(order.total_cents, order.currency)}</span>
                                    <span className="reason">
                                        {order.status === 'delivered'
                                            ? `${order.customer}, ${order.erp_number}`
                                            : (order.last_message ?? order.customer)}
                                    </span>
                                    <time dateTime={order.received_at}>{time(order.received_at)}</time>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    {list.hasNextPage && (
                        <button className="button" onClick={() => list.fetchNextPage()} disabled={list.isFetchingNextPage}>
                            {list.isFetchingNextPage ? 'Loading…' : 'Show older orders'}
                        </button>
                    )}
                </section>

                {number && <OrderDetail key={number} number={number} group={group.id} canAct={user.role === 'operator'} />}
            </main>
        </div>
    );
}
