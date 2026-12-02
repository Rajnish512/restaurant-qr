import { Head, Link } from '@inertiajs/react';
import {
    Bell,
    BellOff,
    ChefHat,
    ClipboardList,
    LogOut,
    NotebookPen,
    Utensils,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';

const SOUND_KEY = 'restaurant-staff-sound';

export function timeAgo(timestamp: string, locale: string) {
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

export function minutesSince(timestamp: string) {
    return Math.max(
        0,
        Math.floor((Date.now() - new Date(timestamp).getTime()) / 60000),
    );
}

export const requestLabels: Record<string, string> = {
    waiter: 'Wants their server',
    bill: 'Asked for the bill',
};

/**
 * Plays a chime and counts new items whenever a key appears that wasn't there before.
 * Keys present on first load don't alert. Browsers only allow sound after a click,
 * so staff turn it on with the bell button (the choice is remembered on this device).
 */
export function useServiceAlerts(keys: string[]) {
    const seen = useRef<Set<string> | null>(null);
    const audio = useRef<AudioContext | null>(null);
    const [unread, setUnread] = useState(0);
    const [soundOn, setSoundOn] = useState(false);

    const chime = useCallback(() => {
        const context = audio.current;
        if (!context) return;
        void context.resume();
        [880, 1175].forEach((frequency, index) => {
            const start = context.currentTime + index * 0.18;
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(0.3, start + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.35);
            oscillator.connect(gain).connect(context.destination);
            oscillator.start(start);
            oscillator.stop(start + 0.4);
        });
    }, []);

    const enableSound = useCallback(() => {
        audio.current ??= new AudioContext();
        setSoundOn(true);
        try {
            localStorage.setItem(SOUND_KEY, '1');
        } catch {}
    }, []);

    function toggleSound() {
        if (soundOn) {
            setSoundOn(false);
            try {
                localStorage.removeItem(SOUND_KEY);
            } catch {}
            return;
        }
        enableSound();
        chime();
    }

    // Sound was on last time: turn it back on at the first tap on the page.
    useEffect(() => {
        let wanted = false;
        try {
            wanted = localStorage.getItem(SOUND_KEY) === '1';
        } catch {}
        if (!wanted) return;
        const resume = () => enableSound();
        window.addEventListener('pointerdown', resume, { once: true });
        return () => window.removeEventListener('pointerdown', resume);
    }, [enableSound]);

    const signature = keys.join(',');
    useEffect(() => {
        const current = signature ? signature.split(',') : [];
        if (seen.current === null) {
            seen.current = new Set(current);
            return;
        }
        const fresh = current.filter((key) => !seen.current!.has(key));
        if (fresh.length === 0) return;
        fresh.forEach((key) => seen.current!.add(key));
        setUnread((count) => count + fresh.length);
        if (soundOn) chime();
    }, [signature, soundOn, chime]);

    // Any tap or coming back to the tab counts as having seen the new items.
    useEffect(() => {
        const clear = () => setUnread(0);
        const visible = () => {
            if (document.visibilityState === 'visible' && document.hasFocus())
                clear();
        };
        window.addEventListener('pointerdown', clear);
        window.addEventListener('focus', clear);
        document.addEventListener('visibilitychange', visible);
        return () => {
            window.removeEventListener('pointerdown', clear);
            window.removeEventListener('focus', clear);
            document.removeEventListener('visibilitychange', visible);
        };
    }, []);

    return { unread, soundOn, toggleSound };
}

type Section = 'orders' | 'kitchen' | 'menu';

export function StaffShell({
    title,
    section,
    alerts,
    wide = false,
    children,
}: {
    title: string;
    section: Section;
    alerts?: ReturnType<typeof useServiceAlerts>;
    wide?: boolean;
    children: ReactNode;
}) {
    const links: {
        id: Section;
        href: string;
        label: string;
        icon: typeof ClipboardList;
    }[] = [
        { id: 'orders', href: '/staff', label: 'Orders', icon: ClipboardList },
        {
            id: 'kitchen',
            href: '/staff/kitchen',
            label: 'Kitchen',
            icon: ChefHat,
        },
        { id: 'menu', href: '/staff/menu', label: 'Menu', icon: NotebookPen },
    ];

    return (
        <div className={'restaurant' + (wide ? ' kitchen-screen' : '')}>
            <Head
                title={
                    alerts?.unread ? `(${alerts.unread}) New · ${title}` : title
                }
            />
            <header className="restaurant-header">
                <div
                    className={
                        (wide ? 'kitchen-wrap' : 'restaurant-wrap') +
                        ' header-inner'
                    }
                >
                    <Link href="/" className="wordmark">
                        <span className="brand-icon">
                            <Utensils size={20} />
                        </span>
                        <span className="staff-wordmark">Staff</span>
                    </Link>
                    <nav className="staff-nav" aria-label="Staff sections">
                        {links.map(({ id, href, label, icon: Icon }) => (
                            <Link
                                key={id}
                                href={href}
                                aria-current={
                                    section === id ? 'page' : undefined
                                }
                            >
                                <Icon size={17} /> <span>{label}</span>
                            </Link>
                        ))}
                    </nav>
                    <div className="header-actions">
                        {alerts && (
                            <button
                                className="staff-link"
                                aria-pressed={alerts.soundOn}
                                onClick={alerts.toggleSound}
                                title={
                                    alerts.soundOn
                                        ? 'Turn off the new-order sound'
                                        : 'Play a sound for new orders and table requests'
                                }
                            >
                                {alerts.soundOn ? (
                                    <Bell size={16} />
                                ) : (
                                    <BellOff size={16} />
                                )}
                                <span className="hide-small">
                                    {alerts.soundOn ? 'Sound on' : 'Sound off'}
                                </span>
                            </button>
                        )}
                        <Link
                            className="staff-link"
                            href="/logout"
                            method="post"
                            as="button"
                            aria-label="Sign out"
                        >
                            <LogOut size={16} />{' '}
                            <span className="hide-small">Sign out</span>
                        </Link>
                    </div>
                </div>
            </header>
            {children}
        </div>
    );
}
