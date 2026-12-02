import { Link, router, useForm, usePoll } from '@inertiajs/react';
import {
    Download,
    HandPlatter,
    QrCode,
    ReceiptText,
    RefreshCw,
} from 'lucide-react';
import QRCode from 'qrcode';
import { useState } from 'react';
import {
    requestLabels,
    StaffShell,
    timeAgo,
    useServiceAlerts,
} from '@/components/restaurant/staff-shell';
import { formatMoney } from './money';

type Table = { id: number; name: string; url: string };
type Order = {
    id: number;
    status: string;
    dining_table: { name: string };
    currency: string;
    total: number;
    note: string | null;
    created_at: string;
    items: { name: string; quantity: number }[];
};
type Orders = {
    data: Order[];
    prev_page_url: string | null;
    next_page_url: string | null;
};
export type ServiceRequest = {
    id: number;
    type: string;
    table: string;
    created_at: string;
};
type Summary = {
    orders: number;
    revenue: number;
    average: number;
    cancelled: number;
    top_dishes: { name: string; quantity: number; revenue: number }[];
};

export default function Staff({
    orders,
    tables,
    requests,
    summary,
    currency,
    locale,
}: {
    orders: Orders;
    tables: Table[];
    requests: ServiceRequest[];
    summary: Summary;
    currency: string;
    locale: string;
}) {
    usePoll(10000, { only: ['orders', 'requests', 'summary'] });
    const alerts = useServiceAlerts([
        ...orders.data
            .filter((order) => order.status === 'received')
            .map((order) => 'o' + order.id),
        ...requests.map((request) => 'r' + request.id),
    ]);
    const form = useForm({ name: '' });
    const [qr, setQr] = useState<{ table: Table; image: string } | null>(null);
    const [qrError, setQrError] = useState('');
    const [updating, setUpdating] = useState<number | null>(null);
    const money = (amount: number) => formatMoney(amount, currency, locale);

    async function showCode(table: Table) {
        setQr(null);
        setQrError('');
        try {
            setQr({
                table,
                image: await QRCode.toDataURL(table.url, {
                    width: 500,
                    margin: 4,
                }),
            });
        } catch {
            setQrError(
                'The QR code could not be generated. Try again or open the table menu directly.',
            );
        }
    }

    function newLink(table: Table) {
        if (
            !window.confirm(
                'Make a new link for ' +
                    table.name +
                    '? Its current QR code will stop working, so you will need to print the new one.',
            )
        )
            return;
        router.post(
            '/staff/tables/' + table.id + '/new-link',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (qr?.table.id === table.id) setQr(null);
                },
            },
        );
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

    function resolve(request: ServiceRequest) {
        router.patch(
            '/staff/requests/' + request.id,
            {},
            { preserveScroll: true },
        );
    }

    return (
        <StaffShell title="Orders" section="orders" alerts={alerts}>
            <main className="restaurant-wrap staff-main">
                <h1>Service dashboard</h1>

                <section
                    className="staff-card summary-card"
                    aria-labelledby="today-title"
                >
                    <h2 id="today-title">Today</h2>
                    <dl className="summary-stats">
                        <div>
                            <dt>Orders</dt>
                            <dd>{summary.orders}</dd>
                        </div>
                        <div>
                            <dt>Revenue</dt>
                            <dd>{money(summary.revenue)}</dd>
                        </div>
                        <div>
                            <dt>Average order</dt>
                            <dd>{money(summary.average)}</dd>
                        </div>
                        <div>
                            <dt>Cancelled</dt>
                            <dd>{summary.cancelled}</dd>
                        </div>
                    </dl>
                    {summary.top_dishes.length > 0 ? (
                        <>
                            <h3>Best sellers</h3>
                            <ol className="top-dishes">
                                {summary.top_dishes.map((dish) => (
                                    <li key={dish.name}>
                                        <span>{dish.name}</span>
                                        <span className="payment-note">
                                            {dish.quantity} sold ·{' '}
                                            {money(dish.revenue)}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </>
                    ) : (
                        <p className="payment-note">
                            No orders yet today. Cancelled orders don't count
                            toward revenue.
                        </p>
                    )}
                </section>

                {requests.length > 0 && (
                    <section
                        className="staff-card requests-card"
                        aria-labelledby="requests-title"
                    >
                        <h2 id="requests-title">Tables waiting</h2>
                        <ul className="cart-lines">
                            {requests.map((request) => (
                                <li key={request.id}>
                                    <span className="request-line">
                                        {request.type === 'bill' ? (
                                            <ReceiptText size={19} />
                                        ) : (
                                            <HandPlatter size={19} />
                                        )}
                                        <strong>{request.table}</strong>{' '}
                                        {requestLabels[request.type] ??
                                            request.type}
                                        <time
                                            className="payment-note"
                                            dateTime={request.created_at}
                                        >
                                            {timeAgo(
                                                request.created_at,
                                                locale,
                                            )}
                                        </time>
                                    </span>
                                    <button
                                        className="add-button"
                                        onClick={() => resolve(request)}
                                    >
                                        Done
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <div className="staff-grid">
                    <section className="staff-card">
                        <h2>Orders</h2>
                        {orders.data.length === 0 && (
                            <p className="payment-note">
                                Orders placed from a table menu will appear
                                here.
                            </p>
                        )}
                        {orders.data.map((order) => (
                            <article className="staff-order" key={order.id}>
                                <div className="total">
                                    <strong>
                                        #{order.id} · {order.dining_table.name}
                                    </strong>
                                    <span>
                                        <time
                                            className="payment-note"
                                            dateTime={order.created_at}
                                            title={new Date(
                                                order.created_at,
                                            ).toLocaleString(locale)}
                                        >
                                            {timeAgo(order.created_at, locale)}
                                        </time>{' '}
                                        <span className="status-label">
                                            {order.status}
                                        </span>
                                    </span>
                                </div>
                                <ul>
                                    {order.items.map((item, index) => (
                                        <li key={index}>
                                            {item.quantity} × {item.name}
                                        </li>
                                    ))}
                                </ul>
                                {order.note && (
                                    <p>
                                        <strong>Note</strong> {order.note}
                                    </p>
                                )}
                                <div className="staff-actions">
                                    <strong>
                                        {formatMoney(
                                            order.total,
                                            order.currency,
                                            locale,
                                        )}
                                    </strong>
                                    {order.status === 'received' && (
                                        <button
                                            className="add-button"
                                            disabled={updating !== null}
                                            onClick={() =>
                                                update(order, 'preparing')
                                            }
                                        >
                                            Start preparing
                                        </button>
                                    )}
                                    {order.status === 'preparing' && (
                                        <button
                                            className="add-button"
                                            disabled={updating !== null}
                                            onClick={() =>
                                                update(order, 'served')
                                            }
                                        >
                                            Mark served
                                        </button>
                                    )}
                                    {['received', 'preparing'].includes(
                                        order.status,
                                    ) && (
                                        <button
                                            className="staff-link"
                                            disabled={updating !== null}
                                            onClick={() =>
                                                update(order, 'cancelled')
                                            }
                                        >
                                            Cancel
                                        </button>
                                    )}
                                </div>
                            </article>
                        ))}
                        <nav className="staff-actions" aria-label="Order pages">
                            {orders.prev_page_url && (
                                <Link
                                    className="staff-link"
                                    href={orders.prev_page_url}
                                >
                                    Previous
                                </Link>
                            )}
                            {orders.next_page_url && (
                                <Link
                                    className="staff-link"
                                    href={orders.next_page_url}
                                >
                                    Next
                                </Link>
                            )}
                        </nav>
                    </section>
                    <section className="staff-card">
                        <h2>Table QR codes</h2>
                        <form
                            className="table-form"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.post('/staff/tables', {
                                    preserveScroll: true,
                                    onSuccess: () => form.reset(),
                                });
                            }}
                        >
                            <label htmlFor="table-name">Table name</label>
                            <div>
                                <input
                                    id="table-name"
                                    placeholder="Table 7"
                                    required
                                    maxLength={50}
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                />
                                <button
                                    className="primary"
                                    disabled={form.processing}
                                >
                                    Add table
                                </button>
                            </div>
                            {form.errors.name && (
                                <p role="alert" className="form-errors">
                                    {form.errors.name}
                                </p>
                            )}
                        </form>
                        <ul className="cart-lines">
                            {tables.map((table) => (
                                <li key={table.id}>
                                    <a className="staff-link" href={table.url}>
                                        {table.name}
                                    </a>
                                    <div className="staff-actions">
                                        <button
                                            className="add-button"
                                            onClick={() => void showCode(table)}
                                        >
                                            <QrCode size={17} /> QR code
                                        </button>
                                        <button
                                            className="staff-link"
                                            onClick={() => newLink(table)}
                                        >
                                            <RefreshCw size={17} /> New link
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                        {qrError && (
                            <p role="alert" className="form-errors">
                                {qrError}
                            </p>
                        )}
                        {qr && (
                            <div className="qr-result">
                                <h3>{qr.table.name}</h3>
                                <img
                                    width="238"
                                    height="238"
                                    src={qr.image}
                                    alt={
                                        'Scan to open the menu for ' +
                                        qr.table.name
                                    }
                                />
                                <a
                                    className="primary"
                                    href={qr.image}
                                    download={'table-' + qr.table.id + '.png'}
                                >
                                    <Download size={17} /> Download PNG
                                </a>
                            </div>
                        )}
                    </section>
                </div>
            </main>
        </StaffShell>
    );
}
