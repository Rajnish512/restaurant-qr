import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import { Download, LogOut, QrCode, RefreshCw, Utensils } from 'lucide-react';
import QRCode from 'qrcode';
import { useState } from 'react';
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
function timeAgo(timestamp: string, locale: string) {
    const minutes = Math.max(
        0,
        Math.round((Date.now() - new Date(timestamp).getTime()) / 60000),
    );
    if (minutes < 1) return 'Just now';
    const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    return minutes < 60
        ? format.format(-minutes, 'minute')
        : format.format(-Math.floor(minutes / 60), 'hour');
}
type Orders = {
    data: Order[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function Staff({
    orders,
    tables,
    locale,
}: {
    orders: Orders;
    tables: Table[];
    locale: string;
}) {
    usePoll(10000, { only: ['orders'] });
    const form = useForm({ name: '' });
    const [qr, setQr] = useState<{ table: Table; image: string } | null>(null);
    const [qrError, setQrError] = useState('');
    const [updating, setUpdating] = useState<number | null>(null);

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

    return (
        <div className="restaurant">
            <Head title="Restaurant staff" />
            <header className="restaurant-header">
                <div className="restaurant-wrap header-inner">
                    <Link href="/" className="wordmark">
                        <span className="brand-icon">
                            <Utensils size={20} />
                        </span>
                        Restaurant staff
                    </Link>
                    <Link
                        className="staff-link"
                        href="/logout"
                        method="post"
                        as="button"
                    >
                        <LogOut size={16} /> Sign out
                    </Link>
                </div>
            </header>
            <main className="restaurant-wrap staff-main">
                <h1>Service dashboard</h1>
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
        </div>
    );
}
