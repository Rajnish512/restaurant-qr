import { router, usePoll } from '@inertiajs/react';
import { Expand, HandPlatter, ReceiptText, Shrink } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    minutesSince,
    requestLabels,
    StaffShell,
    useServiceAlerts,
} from '@/components/restaurant/staff-shell';
import type { ServiceRequest } from './staff';

type Order = {
    id: number;
    status: 'received' | 'preparing';
    dining_table: { name: string };
    note: string | null;
    created_at: string;
    items: { name: string; quantity: number }[];
};

/** Orders waiting longer than this are highlighted. */
const LATE_MINUTES = 15;

export default function Kitchen({
    orders,
    requests,
}: {
    orders: Order[];
    requests: ServiceRequest[];
    locale: string;
}) {
    usePoll(5000, { only: ['orders', 'requests'] });
    const alerts = useServiceAlerts([
        ...orders
            .filter((order) => order.status === 'received')
            .map((order) => 'o' + order.id),
        ...requests.map((request) => 'r' + request.id),
    ]);
    const [updating, setUpdating] = useState<number | null>(null);
    const [fullscreen, setFullscreen] = useState(false);
    // Re-render every 30 seconds so the waiting times stay current between polls.
    const [, setTick] = useState(0);

    useEffect(() => {
        const timer = window.setInterval(
            () => setTick((tick) => tick + 1),
            30000,
        );
        const sync = () => setFullscreen(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', sync);
        return () => {
            window.clearInterval(timer);
            document.removeEventListener('fullscreenchange', sync);
        };
    }, []);

    function toggleFullscreen() {
        if (document.fullscreenElement) void document.exitFullscreen();
        else
            void document.documentElement.requestFullscreen?.().catch(() => {});
    }

    function update(order: Order, status: string) {
        router.patch(
            '/staff/orders/' + order.id,
            { status },
            {
                preserveScroll: true,
                onStart: () => setUpdating(order.id),
                onFinish: () => setUpdating(null),
            },
        );
    }

    return (
        <StaffShell title="Kitchen" section="kitchen" alerts={alerts} wide>
            <main className="kitchen-wrap kitchen-main">
                <div className="kitchen-heading">
                    <h1>
                        Kitchen{' '}
                        <span className="payment-note">
                            {orders.length} open
                        </span>
                    </h1>
                    <button className="staff-link" onClick={toggleFullscreen}>
                        {fullscreen ? (
                            <Shrink size={18} />
                        ) : (
                            <Expand size={18} />
                        )}{' '}
                        {fullscreen ? 'Exit full screen' : 'Full screen'}
                    </button>
                </div>

                {requests.length > 0 && (
                    <ul
                        className="kitchen-requests"
                        aria-label="Tables waiting"
                    >
                        {requests.map((request) => (
                            <li key={request.id}>
                                {request.type === 'bill' ? (
                                    <ReceiptText size={20} />
                                ) : (
                                    <HandPlatter size={20} />
                                )}
                                <strong>{request.table}</strong>{' '}
                                {requestLabels[request.type] ?? request.type}
                                <button
                                    className="add-button"
                                    onClick={() =>
                                        router.patch(
                                            '/staff/requests/' + request.id,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Done
                                </button>
                            </li>
                        ))}
                    </ul>
                )}

                {orders.length === 0 ? (
                    <p className="kitchen-empty">
                        No orders waiting. New orders appear here automatically.
                    </p>
                ) : (
                    <div className="kitchen-grid">
                        {orders.map((order) => {
                            const waited = minutesSince(order.created_at);
                            return (
                                <article
                                    key={order.id}
                                    className={
                                        'kitchen-ticket ' +
                                        order.status +
                                        (waited >= LATE_MINUTES ? ' late' : '')
                                    }
                                >
                                    <header>
                                        <strong>
                                            {order.dining_table.name}
                                        </strong>
                                        <span>#{order.id}</span>
                                    </header>
                                    <p className="kitchen-meta">
                                        <span className="status-label">
                                            {order.status}
                                        </span>
                                        <span>
                                            {waited < 1
                                                ? 'Just now'
                                                : waited + ' min'}
                                        </span>
                                    </p>
                                    <ul>
                                        {order.items.map((item, index) => (
                                            <li key={index}>
                                                <b>{item.quantity}×</b>{' '}
                                                {item.name}
                                            </li>
                                        ))}
                                    </ul>
                                    {order.note && (
                                        <p className="kitchen-note">
                                            {order.note}
                                        </p>
                                    )}
                                    <footer>
                                        {order.status === 'received' ? (
                                            <button
                                                className="primary"
                                                disabled={updating !== null}
                                                onClick={() =>
                                                    update(order, 'preparing')
                                                }
                                            >
                                                Start preparing
                                            </button>
                                        ) : (
                                            <button
                                                className="primary"
                                                disabled={updating !== null}
                                                onClick={() =>
                                                    update(order, 'served')
                                                }
                                            >
                                                Mark served
                                            </button>
                                        )}
                                    </footer>
                                </article>
                            );
                        })}
                    </div>
                )}
            </main>
        </StaffShell>
    );
}
