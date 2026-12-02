import { router, useForm } from '@inertiajs/react';
import { ImageOff, Pencil, Plus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { StaffShell } from '@/components/restaurant/staff-shell';
import { formatMoney } from './money';

type Item = {
    id: number;
    name: string;
    category: string;
    description: string;
    price: number;
    image: string | null;
    tag: string | null;
    sold_out: boolean;
};

type Fields = {
    name: string;
    category: string;
    description: string;
    price: string;
    tag: string;
    photo: File | null;
    remove_photo: boolean;
};

export default function StaffMenu({
    items,
    categories,
    currency,
    locale,
}: {
    items: Item[];
    categories: Record<string, string>;
    currency: string;
    locale: string;
}) {
    const firstCategory = Object.keys(categories)[0] ?? '';
    const blank: Fields = {
        name: '',
        category: firstCategory,
        description: '',
        price: '',
        tag: '',
        photo: null,
        remove_photo: false,
    };
    const form = useForm<Fields>(blank);
    const [editing, setEditing] = useState<Item | null>(null);
    const [busy, setBusy] = useState<number | null>(null);
    const formRef = useRef<HTMLFormElement>(null);
    const photoInput = useRef<HTMLInputElement>(null);

    function startEdit(item: Item) {
        setEditing(item);
        form.clearErrors();
        form.setData({
            name: item.name,
            category: item.category,
            description: item.description,
            price: (item.price / 100).toString(),
            tag: item.tag ?? '',
            photo: null,
            remove_photo: false,
        });
        if (photoInput.current) photoInput.current.value = '';
        formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function reset() {
        setEditing(null);
        form.clearErrors();
        form.setData(blank);
        if (photoInput.current) photoInput.current.value = '';
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.post(editing ? '/staff/menu/' + editing.id : '/staff/menu', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: reset,
        });
    }

    function toggleSoldOut(item: Item) {
        router.patch(
            '/staff/menu/' + item.id + '/sold-out',
            { sold_out: !item.sold_out },
            {
                preserveScroll: true,
                onStart: () => setBusy(item.id),
                onFinish: () => setBusy(null),
            },
        );
    }

    function remove(item: Item) {
        if (
            !window.confirm(
                'Delete ' +
                    item.name +
                    ' from the menu? Past orders keep their copy of it.',
            )
        )
            return;
        router.delete('/staff/menu/' + item.id, {
            preserveScroll: true,
            onSuccess: () => {
                if (editing?.id === item.id) reset();
            },
        });
    }

    const money = (amount: number) => formatMoney(amount, currency, locale);
    const groups = Object.entries(categories).map(([key, label]) => ({
        key,
        label,
        items: items.filter((item) => item.category === key),
    }));
    const soldOutCount = items.filter((item) => item.sold_out).length;

    return (
        <StaffShell title="Menu" section="menu">
            <main className="restaurant-wrap staff-main">
                <h1>Menu</h1>
                <p className="payment-note menu-intro">
                    Changes show on guests' phones straight away.{' '}
                    {soldOutCount > 0 && (
                        <strong>{soldOutCount} sold out.</strong>
                    )}{' '}
                    Past orders keep the names and prices they were placed with.
                </p>
                <div className="staff-grid menu-editor-grid">
                    <section className="staff-card">
                        <h2>Dishes</h2>
                        {groups.map((group) => (
                            <div key={group.key} className="menu-group">
                                <h3>{group.label}</h3>
                                {group.items.length === 0 && (
                                    <p className="payment-note">
                                        No dishes in this category.
                                    </p>
                                )}
                                <ul className="cart-lines">
                                    {group.items.map((item) => (
                                        <li
                                            key={item.id}
                                            className={
                                                item.sold_out
                                                    ? 'is-sold-out'
                                                    : undefined
                                            }
                                        >
                                            <div className="menu-row">
                                                {item.image ? (
                                                    <img
                                                        src={item.image}
                                                        alt=""
                                                        width={56}
                                                        height={56}
                                                    />
                                                ) : (
                                                    <span className="no-photo">
                                                        <ImageOff size={18} />
                                                    </span>
                                                )}
                                                <div>
                                                    <strong>{item.name}</strong>
                                                    <p className="payment-note">
                                                        {money(item.price)}
                                                        {item.tag
                                                            ? ' · ' + item.tag
                                                            : ''}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="staff-actions">
                                                <label className="sold-out-switch">
                                                    <input
                                                        type="checkbox"
                                                        aria-label={
                                                            'Sold out: ' +
                                                            item.name
                                                        }
                                                        checked={item.sold_out}
                                                        disabled={
                                                            busy === item.id
                                                        }
                                                        onChange={() =>
                                                            toggleSoldOut(item)
                                                        }
                                                    />
                                                    Sold out
                                                </label>
                                                <button
                                                    className="add-button"
                                                    aria-label={
                                                        'Edit ' + item.name
                                                    }
                                                    onClick={() =>
                                                        startEdit(item)
                                                    }
                                                >
                                                    <Pencil size={16} /> Edit
                                                </button>
                                                <button
                                                    className="staff-link"
                                                    aria-label={
                                                        'Delete ' + item.name
                                                    }
                                                    onClick={() => remove(item)}
                                                >
                                                    <Trash2 size={16} />
                                                </button>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </section>

                    <section className="staff-card dish-form-card">
                        <h2>{editing ? 'Edit dish' : 'Add a dish'}</h2>
                        <form
                            ref={formRef}
                            className="dish-form"
                            onSubmit={submit}
                        >
                            <label>
                                Name
                                <input
                                    required
                                    maxLength={80}
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                />
                            </label>
                            {form.errors.name && (
                                <p className="form-errors">
                                    {form.errors.name}
                                </p>
                            )}

                            <label>
                                Category
                                <select
                                    value={form.data.category}
                                    onChange={(event) =>
                                        form.setData(
                                            'category',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(categories).map(
                                        ([key, label]) => (
                                            <option key={key} value={key}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            {form.errors.category && (
                                <p className="form-errors">
                                    {form.errors.category}
                                </p>
                            )}

                            <label>
                                Price ({currency})
                                <input
                                    required
                                    inputMode="decimal"
                                    placeholder="445"
                                    value={form.data.price}
                                    onChange={(event) =>
                                        form.setData(
                                            'price',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            {form.errors.price && (
                                <p className="form-errors">
                                    {form.errors.price}
                                </p>
                            )}

                            <label>
                                Description
                                <textarea
                                    maxLength={300}
                                    value={form.data.description}
                                    onChange={(event) =>
                                        form.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            {form.errors.description && (
                                <p className="form-errors">
                                    {form.errors.description}
                                </p>
                            )}

                            <label>
                                Label{' '}
                                <span className="payment-note">
                                    (optional, e.g. Vegetarian or Spicy)
                                </span>
                                <input
                                    maxLength={30}
                                    value={form.data.tag}
                                    onChange={(event) =>
                                        form.setData('tag', event.target.value)
                                    }
                                />
                            </label>
                            {form.errors.tag && (
                                <p className="form-errors">{form.errors.tag}</p>
                            )}

                            <label>
                                Photo{' '}
                                <span className="payment-note">
                                    (JPG, PNG or WebP, up to 4 MB)
                                </span>
                                <input
                                    ref={photoInput}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    onChange={(event) =>
                                        form.setData(
                                            'photo',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                            </label>
                            {form.errors.photo && (
                                <p className="form-errors">
                                    {form.errors.photo}
                                </p>
                            )}
                            {editing?.image && !form.data.photo && (
                                <label className="sold-out-switch">
                                    <input
                                        type="checkbox"
                                        checked={form.data.remove_photo}
                                        onChange={(event) =>
                                            form.setData(
                                                'remove_photo',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Remove the current photo
                                </label>
                            )}

                            <div className="staff-actions">
                                <button
                                    className="primary"
                                    disabled={form.processing}
                                >
                                    {editing ? (
                                        'Save changes'
                                    ) : (
                                        <>
                                            <Plus size={17} /> Add dish
                                        </>
                                    )}
                                </button>
                                {editing && (
                                    <button
                                        type="button"
                                        className="staff-link"
                                        onClick={reset}
                                    >
                                        Cancel
                                    </button>
                                )}
                            </div>
                        </form>
                    </section>
                </div>
            </main>
        </StaffShell>
    );
}
