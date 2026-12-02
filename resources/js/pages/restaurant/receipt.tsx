import { Head, Link, usePoll } from '@inertiajs/react';
import { CheckCircle2, Utensils } from 'lucide-react';
import { useEffect } from 'react';
import { formatMoney } from './money';

type Order = {
    id: number;
    status: string;
    total: number;
    currency: string;
    items: { name: string; quantity: number; unit_price: number }[];
};

export default function Receipt({
    order,
    table,
    locale,
}: {
    order: Order;
    table: { name: string; token: string };
    locale: string;
}) {
    const { stop } = usePoll(12000, { only: ['order'] });
    const finished = order.status === 'served' || order.status === 'cancelled';
    // Served and cancelled orders never change again, so stop checking for updates.
    useEffect(() => {
        if (finished) stop();
    }, [finished, stop]);

    return (
        <main className="restaurant receipt-shell">
            <Head title="Order receipt" />
            <section className="receipt">
                <CheckCircle2 size={38} />
                <div className="eyebrow">
                    {table.name} · Order #{order.id}
                </div>
                <h1>
                    {order.status === 'cancelled'
                        ? 'Order cancelled'
                        : 'Order received'}
                </h1>
                <p aria-live="polite">
                    Status{' '}
                    <strong className="capitalize">{order.status}</strong>
                </p>
                <ul className="cart-lines">
                    {order.items.map((item, index) => (
                        <li key={index}>
                            <span>
                                {item.quantity} × {item.name}
                            </span>
                            <strong>
                                {formatMoney(
                                    item.quantity * item.unit_price,
                                    order.currency,
                                    locale,
                                )}
                            </strong>
                        </li>
                    ))}
                </ul>
                <div className="total">
                    <span>Total</span>
                    <strong>
                        {formatMoney(order.total, order.currency, locale)}
                    </strong>
                </div>
                {order.status !== 'cancelled' && (
                    <p className="payment-note">
                        Pay with your server at the table.
                    </p>
                )}
                <Link className="primary" href={'/table/' + table.token}>
                    <Utensils size={18} /> Back to menu
                </Link>
            </section>
        </main>
    );
}
