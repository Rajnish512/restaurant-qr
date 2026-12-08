import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Check,
    Coffee,
    HandPlatter,
    MapPin,
    Minus,
    Pizza,
    Plus,
    ReceiptText,
    Search,
    ShoppingBag,
    Utensils,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { formatMoney } from './money';

type Item = {
    id: string;
    name: string;
    description: string;
    category: string;
    price: number;
    image: string | null;
    tag: string | null;
    sold_out: boolean;
};
type ServiceType = 'waiter' | 'bill';
const serviceSent: Record<ServiceType, string> = {
    waiter: 'Your server has been told and will be with you shortly.',
    bill: 'Your server will bring the bill shortly.',
};
type Table = { name: string; token: string };
type Restaurant = {
    hero_image: string;
    hero_title: string;
    hero_subtitle: string;
    name: string;
    tagline: string;
    description: string;
    currency: string;
    locale: string;
    categories: Record<string, string>;
    items: Item[];
};
const sectionIcons = {
    small: Utensils,
    pasta: Utensils,
    pizza: Pizza,
    dessert: Coffee,
    drinks: Coffee,
};

function generateSubmissionId() {
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join('-');
}

export default function Menu({
    restaurant,
    table,
}: {
    restaurant: Restaurant;
    table: Table | null;
}) {
    const demoTable =
        (usePage().props.demo as { table?: string | null } | null)?.table ??
        null;
    const [category, setCategory] = useState('');
    const [search, setSearch] = useState('');
    const [cart, setCart] = useState<Record<string, number>>({});
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<string[]>([]);
    const [pending, setPending] = useState(false);
    const submission = useRef('');
    const dialog = useRef<HTMLDialogElement>(null);
    const cartKey = table ? 'restaurant-cart-' + table.token : null;
    const [loadedKey, setLoadedKey] = useState<string | null>(null);
    const [service, setService] = useState<{
        type: ServiceType;
        status: 'sending' | 'sent';
    } | null>(null);

    function requestService(type: ServiceType) {
        if (!table || service?.status === 'sending') return;
        router.post(
            '/table/' + table.token + '/requests',
            { type },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setService({ type, status: 'sending' }),
                onSuccess: () => setService({ type, status: 'sent' }),
                onError: () => setService(null),
            },
        );
    }

    useEffect(() => {
        if (!cartKey || loadedKey === cartKey) return;
        let stored: Record<string, unknown> = {};
        try {
            stored = JSON.parse(localStorage.getItem(cartKey) || '{}') ?? {};
        } catch {}
        // Keep only dishes still on the menu, with a quantity the server accepts.
        const saved: Record<string, number> = {};
        for (const item of restaurant.items) {
            if (item.sold_out) continue;
            const quantity = stored[item.id];
            if (
                typeof quantity === 'number' &&
                Number.isInteger(quantity) &&
                quantity >= 1
            ) {
                saved[item.id] = Math.min(20, quantity);
            }
        }
        setCart(saved);
        setLoadedKey(cartKey);
    }, [cartKey, loadedKey, restaurant.items]);

    useEffect(() => {
        if (cartKey && loadedKey === cartKey) {
            try {
                localStorage.setItem(cartKey, JSON.stringify(cart));
            } catch {}
        }
    }, [cartKey, loadedKey, cart]);

    const money = (price: number) =>
        formatMoney(price, restaurant.currency, restaurant.locale);
    const visible = restaurant.items.filter(
        (item) =>
            (!category || category === item.category) &&
            [
                item.name,
                item.description,
                item.tag,
                restaurant.categories[item.category],
            ]
                .join(' ')
                .toLowerCase()
                .includes(search.trim().toLowerCase()),
    );
    // Sold-out dishes drop out of the order but stay saved, in case they come back.
    const lines = restaurant.items.filter(
        (item) => !item.sold_out && cart[item.id] > 0,
    );
    const count = lines.reduce((sum, item) => sum + cart[item.id], 0);
    const total = lines.reduce(
        (sum, item) => sum + item.price * cart[item.id],
        0,
    );

    function change(item: Item, amount: number) {
        if (pending) return;
        setCart((current) => ({
            ...current,
            [item.id]: Math.max(
                0,
                Math.min(20, (current[item.id] || 0) + amount),
            ),
        }));
        setErrors([]);
    }

    function submit() {
        if (!table || !lines.length || pending) return;
        submission.current ||=
            globalThis.crypto.randomUUID?.() ?? generateSubmissionId();
        router.post(
            '/table/' + table.token + '/orders',
            {
                submission_id: submission.current,
                items: lines.map((item) => ({
                    id: item.id,
                    quantity: cart[item.id],
                })),
                note,
            },
            {
                onStart: () => {
                    setPending(true);
                    setErrors([]);
                },
                onError: (messages) => {
                    // Several lines can fail for the same reason, so show each message once.
                    setErrors([...new Set(Object.values(messages))]);
                    submission.current = '';
                    // A dish may have been removed since the page loaded: fetch the current
                    // menu so removed dishes drop out of the order.
                    if (
                        Object.keys(messages).some((key) =>
                            key.startsWith('items.'),
                        )
                    ) {
                        router.reload({ only: ['restaurant'] });
                    }
                },
                onSuccess: () => {
                    try {
                        if (cartKey) localStorage.removeItem(cartKey);
                    } catch {}
                },
                onFinish: () => setPending(false),
            },
        );
    }

    return (
        <div className="restaurant">
            <Head title={restaurant.name} />
            <header className="restaurant-header">
                <div className="restaurant-wrap header-inner">
                    <a href="#top" className="wordmark">
                        <span className="brand-icon">
                            <Utensils size={20} />
                        </span>
                        {restaurant.name}
                    </a>
                    <div className="header-actions">
                        {table && (
                            <span className="table-label">
                                <MapPin size={16} /> {table.name}
                            </span>
                        )}
                        {table ? (
                            <button
                                className="primary bag-button"
                                onClick={() => dialog.current?.showModal()}
                            >
                                <ShoppingBag size={17} /> <span>Order</span>
                                <b>{count}</b>
                            </button>
                        ) : (
                            <Link className="staff-link" href="/staff">
                                Staff sign in
                            </Link>
                        )}
                    </div>
                </div>
            </header>
            <main id="top" className="restaurant-wrap">
                <section className="hero">
                    <img
                        className="hero-image"
                        alt=""
                        src={restaurant.hero_image}
                        fetchPriority="high"
                    />
                    <div className="hero-content">
                        <div className="eyebrow">
                            <span />
                            {restaurant.tagline}
                        </div>
                        <h1>
                            {restaurant.hero_title}
                            <br />
                            <em>{restaurant.hero_subtitle}</em>
                        </h1>
                        <p>{restaurant.description}</p>
                        <a className="hero-link" href="#menu">
                            Explore the menu
                        </a>
                    </div>
                </section>
                {table && (
                    <section
                        className="service-bar"
                        aria-label="Ask for service"
                    >
                        <button
                            className="staff-link"
                            disabled={service?.status === 'sending'}
                            onClick={() => requestService('waiter')}
                        >
                            <HandPlatter size={17} /> Call waiter
                        </button>
                        <button
                            className="staff-link"
                            disabled={service?.status === 'sending'}
                            onClick={() => requestService('bill')}
                        >
                            <ReceiptText size={17} /> Ask for the bill
                        </button>
                        <p role="status" className="payment-note">
                            {service?.status === 'sent' &&
                                serviceSent[service.type]}
                        </p>
                    </section>
                )}
                <section
                    id="menu"
                    className="menu-section"
                    aria-labelledby="menu-title"
                >
                    <div className="menu-heading">
                        <div>
                            <p className="eyebrow">ORDER FROM YOUR TABLE</p>
                            <h2 id="menu-title">The menu</h2>
                        </div>
                        <label className="menu-search">
                            <Search size={19} />
                            <input
                                aria-label="Search dishes"
                                placeholder="Search dishes…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </label>
                    </div>
                    <div className="categories" aria-label="Menu categories">
                        <button
                            aria-pressed={!category}
                            onClick={() => setCategory('')}
                        >
                            <Utensils size={16} /> All dishes
                        </button>
                        {Object.entries(restaurant.categories).map(
                            ([id, name]) => {
                                const Icon =
                                    sectionIcons[
                                        id as keyof typeof sectionIcons
                                    ] ?? Utensils;
                                return (
                                    <button
                                        key={id}
                                        aria-pressed={category === id}
                                        onClick={() => setCategory(id)}
                                    >
                                        <Icon size={16} /> {name}
                                    </button>
                                );
                            },
                        )}
                    </div>
                    {!table && demoTable && (
                        <p className="scan-note">
                            <MapPin size={16} className="shrink-0" />
                            <span>
                                Demo: guests scan a QR code at their table.{' '}
                                <a href={'/table/' + demoTable}>
                                    Open Table 1 to try ordering
                                </a>{' '}
                                or <a href="/login">see the staff side</a>.
                            </span>
                        </p>
                    )}
                    {!table && !demoTable && (
                        <p className="scan-note">
                            <MapPin size={16} /> Scan the QR code at your table
                            to place an order.
                        </p>
                    )}
                    <div className="menu-grid">
                        {visible.map((item) => (
                            <article
                                className={
                                    'dish' + (item.sold_out ? ' sold-out' : '')
                                }
                                key={item.id}
                            >
                                <div className="dish-photo">
                                    {item.image ? (
                                        <img
                                            alt=""
                                            src={item.image}
                                            loading="lazy"
                                        />
                                    ) : (
                                        <span className="dish-photo-empty">
                                            <Utensils size={30} />
                                        </span>
                                    )}
                                    {item.tag && (
                                        <span className="dish-tag">
                                            {item.tag}
                                        </span>
                                    )}
                                </div>
                                <div className="dish-copy">
                                    <span className="dish-category">
                                        {restaurant.categories[item.category]}
                                    </span>
                                    <h3>{item.name}</h3>
                                    <p>{item.description}</p>
                                    <div className="dish-bottom">
                                        <strong>{money(item.price)}</strong>
                                        {item.sold_out ? (
                                            <span className="sold-out-label">
                                                Sold out
                                            </span>
                                        ) : (
                                            table &&
                                            (cart[item.id] > 0 ? (
                                                <div className="stepper">
                                                    <button
                                                        disabled={pending}
                                                        aria-label={
                                                            'Remove one ' +
                                                            item.name
                                                        }
                                                        onClick={() =>
                                                            change(item, -1)
                                                        }
                                                    >
                                                        <Minus size={17} />
                                                    </button>
                                                    <span aria-live="polite">
                                                        {cart[item.id]}
                                                    </span>
                                                    <button
                                                        disabled={
                                                            pending ||
                                                            cart[item.id] >= 20
                                                        }
                                                        aria-label={
                                                            'Add one ' +
                                                            item.name
                                                        }
                                                        onClick={() =>
                                                            change(item, 1)
                                                        }
                                                    >
                                                        <Plus size={17} />
                                                    </button>
                                                </div>
                                            ) : (
                                                <button
                                                    className="add-button"
                                                    disabled={pending}
                                                    aria-label={
                                                        'Add ' + item.name
                                                    }
                                                    onClick={() =>
                                                        change(item, 1)
                                                    }
                                                >
                                                    <Plus size={19} /> Add
                                                </button>
                                            ))
                                        )}
                                    </div>
                                </div>
                            </article>
                        ))}
                    </div>
                    {!visible.length && (
                        <div className="empty">
                            No dishes match your search.{' '}
                            <button
                                onClick={() => {
                                    setSearch('');
                                    setCategory('');
                                }}
                            >
                                Clear filters
                            </button>
                        </div>
                    )}
                </section>
            </main>
            <footer className="restaurant-wrap restaurant-footer">
                {restaurant.name}
                <span>
                    Ask your server about allergies or dietary requirements.
                </span>
            </footer>
            {table && count > 0 && (
                <div className="mobile-order">
                    <button
                        className="primary"
                        onClick={() => dialog.current?.showModal()}
                    >
                        <ShoppingBag size={18} /> View order ({count}){' '}
                        <strong>{money(total)}</strong>
                    </button>
                </div>
            )}
            {table && (
                <dialog
                    className="order-dialog"
                    aria-labelledby="order-title"
                    ref={dialog}
                    onClick={(event) => {
                        if (event.target === dialog.current)
                            dialog.current?.close();
                    }}
                >
                    <div className="order-panel">
                        <div className="order-heading">
                            <div>
                                <div className="eyebrow">{table.name}</div>
                                <h2 id="order-title">Your order</h2>
                            </div>
                            <button
                                className="icon-button"
                                aria-label="Close order"
                                onClick={() => dialog.current?.close()}
                            >
                                <X size={23} />
                            </button>
                        </div>
                        {lines.length === 0 ? (
                            <p className="empty">Your order is empty.</p>
                        ) : (
                            <>
                                <ul className="cart-lines">
                                    {lines.map((item) => (
                                        <li key={item.id}>
                                            <div>
                                                <strong>{item.name}</strong>
                                                <p>
                                                    {money(
                                                        item.price *
                                                            cart[item.id],
                                                    )}
                                                </p>
                                            </div>
                                            <div className="stepper">
                                                <button
                                                    aria-label={
                                                        'Remove one ' +
                                                        item.name
                                                    }
                                                    disabled={pending}
                                                    onClick={() =>
                                                        change(item, -1)
                                                    }
                                                >
                                                    <Minus size={17} />
                                                </button>
                                                <span>{cart[item.id]}</span>
                                                <button
                                                    disabled={
                                                        pending ||
                                                        cart[item.id] >= 20
                                                    }
                                                    aria-label={
                                                        'Add one ' + item.name
                                                    }
                                                    onClick={() =>
                                                        change(item, 1)
                                                    }
                                                >
                                                    <Plus size={17} />
                                                </button>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                                <label className="order-note">
                                    Note for the kitchen{' '}
                                    <textarea
                                        maxLength={400}
                                        disabled={pending}
                                        value={note}
                                        onChange={(event) =>
                                            setNote(event.target.value)
                                        }
                                        placeholder="Any requests for your order?"
                                    />
                                </label>
                                <div className="total">
                                    <span>Total</span>
                                    <strong>{money(total)}</strong>
                                </div>
                                <p className="payment-note">
                                    Pay with your server at the table.
                                </p>
                                {errors.length > 0 && (
                                    <ul role="alert" className="form-errors">
                                        {errors.map((error, index) => (
                                            <li key={index}>{error}</li>
                                        ))}
                                    </ul>
                                )}
                                <button
                                    className="primary submit-order"
                                    disabled={pending}
                                    onClick={submit}
                                >
                                    <Check size={19} />{' '}
                                    {pending ? 'Sending…' : 'Place order'}
                                </button>
                            </>
                        )}
                    </div>
                </dialog>
            )}
        </div>
    );
}
