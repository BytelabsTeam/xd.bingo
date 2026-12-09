import { useEffect, useRef, useState } from 'react';
import type { OnlineStatusVisibility } from '@/features/chat/types';
import type { UserListItem } from '@/platform/api/types';
import { apiGet, apiRequest } from '@/platform/api/client';
import {
    IconChevronLeft,
    IconClose,
    IconTrash,
} from '@/components/ui/AppIcon';
import { goBack } from '@/features/stranger/controllers/navigationController';
import { openFaq } from '@/features/stranger/controllers/legalController';
import { openDeleteAccount } from '@/features/stranger/controllers/deleteAccountController';
import {
    loadBlockedPage,
    unblockUser,
} from '@/features/stranger/controllers/profileController';
import { formatBlockedSubtitle, getDefaultAvatarUrl } from '../helpers';
import { useStrangerStore } from '../state/strangerStore';

const SETTINGS_HELP = {
    online: 'اگر «همه» باشد، دیگران می‌توانند ببینند آنلاین هستی. با «هیچ‌کس»، وضعیت آنلاینت برای همه مخفی می‌شود.',
    profile: 'با «نمایش»، پروفایلت در پیشنهادها و جستجو دیده می‌شود. با «مخفی»، موقتاً از دید دیگران خارج می‌شوی تا دوباره نمایش را روشن کنی.',
    blocked: 'اینجا کسانی هستند که مسدود کرده‌ای. با زدن ضربدر کنار هر نفر می‌توانی رفع مسدودیت کنی.',
} as const;

function SettingsHelpTip({ text }: { text: string }) {
    const [open, setOpen] = useState(false);
    const rootRef = useRef<HTMLSpanElement>(null);

    useEffect(() => {
        if (!open) return undefined;
        const onPointer = (event: PointerEvent) => {
            if (!rootRef.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setOpen(false);
        };
        document.addEventListener('pointerdown', onPointer);
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('pointerdown', onPointer);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    return (
        <span className="st-brutal__help" ref={rootRef}>
            <button
                type="button"
                className={`st-brutal__help-btn${open ? ' is-open' : ''}`}
                aria-label="توضیح این بخش"
                aria-expanded={open}
                onClick={() => setOpen((v) => !v)}
            >
                <span className="st-brutal__help-mark" aria-hidden="true">?</span>
            </button>
            {open ? (
                <div className="st-brutal__help-pop" role="tooltip">
                    {text}
                </div>
            ) : null}
        </span>
    );
}

interface BrutalToggleProps {
    title: string;
    helpText: string;
    optionA: { label: string; active: boolean; onSelect: () => void };
    optionB: { label: string; active: boolean; onSelect: () => void };
    disabled?: boolean;
}

function BrutalSettingsToggle({ title, helpText, optionA, optionB, disabled }: BrutalToggleProps) {
    return (
        <section className="st-brutal__section">
            <div className="st-brutal__section-head">
                <SettingsHelpTip text={helpText} />
                <h2 className="st-brutal__section-title">{title}</h2>
            </div>
            <div className="st-brutal__panel">
                <div className="st-brutal__toggle-row">
                    <button
                        type="button"
                        className={`st-brutal__toggle${optionA.active ? ' st-brutal__toggle--active' : ''}`}
                        aria-pressed={optionA.active}
                        onClick={optionA.onSelect}
                        disabled={disabled}
                    >
                        {optionA.label}
                    </button>
                    <button
                        type="button"
                        className={`st-brutal__toggle${optionB.active ? ' st-brutal__toggle--active' : ''}`}
                        aria-pressed={optionB.active}
                        onClick={optionB.onSelect}
                        disabled={disabled}
                    >
                        {optionB.label}
                    </button>
                </div>
            </div>
        </section>
    );
}

function StBrutalBlockedRow({
    item,
    onUnblock,
}: {
    item: UserListItem;
    onUnblock: (userId: number) => void;
}) {
    const defaultAvatar = getDefaultAvatarUrl(item.gender);
    const name = item.display_name || 'کاربر';

    return (
        <div className="st-brutal__blocked-row" role="listitem">
            <img
                className="st-brutal__blocked-avatar"
                src={item.avatar_url || defaultAvatar}
                alt=""
                width={44}
                height={44}
                draggable={false}
            />
            <div className="st-brutal__blocked-copy">
                <p className="st-brutal__blocked-name">{name}</p>
                <p className="st-brutal__blocked-meta">{formatBlockedSubtitle(item.blocked_at)}</p>
            </div>
            <button
                type="button"
                className="st-brutal__unblock-btn"
                aria-label={`رفع مسدودیت ${name}`}
                onClick={() => onUnblock(item.user_id)}
            >
                <IconClose width={16} height={16} />
            </button>
        </div>
    );
}

export function SettingsScreen() {
    const cachedProfile = useStrangerStore((s) => s.cachedProfile);
    const setCachedProfile = useStrangerStore((s) => s.setCachedProfile);
    const blocked = useStrangerStore((s) => s.blocked);
    const blockedLoading = useStrangerStore((s) => s.blockedLoading);
    const showToast = useStrangerStore((s) => s.showToast);

    const [onlineVisibility, setOnlineVisibility] = useState<OnlineStatusVisibility>('Everybody');
    const [breakEnabled, setBreakEnabled] = useState(Boolean(cachedProfile?.break_enabled));
    const [onlineBusy, setOnlineBusy] = useState(false);
    const [breakBusy, setBreakBusy] = useState(false);

    useEffect(() => {
        void loadBlockedPage(false).catch(() => {});
    }, []);

    useEffect(() => {
        let cancelled = false;
        void apiGet<{ preferences?: { online_status_visibility?: OnlineStatusVisibility; break_enabled?: boolean } }>(
            '/settings',
        )
            .then((data) => {
                if (cancelled) {
                    return;
                }
                const vis = data.preferences?.online_status_visibility;
                if (vis === 'Everybody' || vis === 'Nobody') {
                    setOnlineVisibility(vis);
                }
                if (typeof data.preferences?.break_enabled === 'boolean') {
                    setBreakEnabled(data.preferences.break_enabled);
                }
            })
            .catch(() => undefined);
        return () => {
            cancelled = true;
        };
    }, []);

    useEffect(() => {
        if (typeof cachedProfile?.break_enabled === 'boolean') {
            setBreakEnabled(cachedProfile.break_enabled);
        }
    }, [cachedProfile?.break_enabled]);

    const updateOnline = (next: OnlineStatusVisibility) => {
        if (next === onlineVisibility || onlineBusy) {
            return;
        }
        const prev = onlineVisibility;
        setOnlineVisibility(next);
        setOnlineBusy(true);
        void apiRequest('/settings', {
            method: 'PUT',
            body: JSON.stringify({ preferences: { online_status_visibility: next } }),
        })
            .catch(() => setOnlineVisibility(prev))
            .finally(() => setOnlineBusy(false));
    };

    const updateBreak = (hideProfile: boolean) => {
        const next = hideProfile;
        if (next === breakEnabled || breakBusy) {
            return;
        }
        const prev = breakEnabled;
        setBreakEnabled(next);
        setBreakBusy(true);
        void apiRequest('/settings', {
            method: 'PUT',
            body: JSON.stringify({ preferences: { break_enabled: next } }),
        })
            .then(() => {
                const profile = useStrangerStore.getState().cachedProfile;
                if (profile) {
                    setCachedProfile({ ...profile, break_enabled: next });
                }
            })
            .catch(() => setBreakEnabled(prev))
            .finally(() => setBreakBusy(false));
    };

    const onUnblock = (userId: number) => {
        unblockUser(userId).catch((err) => {
            showToast(err instanceof Error ? err.message : 'رفع مسدودیت نشد', 'error');
        });
    };

    const profileHidden = breakEnabled;

    return (
        <section id="screen-settings" className="screen screen-settings screen-settings--brutal active">
            <div className="st-brutal">
                <header className="st-brutal__header">
                    <button
                        type="button"
                        className="st-brutal__icon-btn st-brutal__icon-btn--back"
                        aria-label="بازگشت"
                        onClick={() => goBack()}
                    >
                        <IconChevronLeft width={22} height={22} />
                    </button>
                    <h1 className="st-brutal__title">تنظیمات</h1>
                    <button
                        type="button"
                        className="st-brutal__icon-btn st-brutal__icon-btn--action"
                        aria-label="راهنما"
                        onClick={() => openFaq()}
                    >
                        ?
                    </button>
                </header>

                <BrutalSettingsToggle
                    title="وضعیت آنلاین"
                    helpText={SETTINGS_HELP.online}
                    disabled={onlineBusy}
                    optionA={{
                        label: 'همه',
                        active: onlineVisibility === 'Everybody',
                        onSelect: () => updateOnline('Everybody'),
                    }}
                    optionB={{
                        label: 'هیچ‌کس',
                        active: onlineVisibility === 'Nobody',
                        onSelect: () => updateOnline('Nobody'),
                    }}
                />

                <BrutalSettingsToggle
                    title="نمایش پروفایل"
                    helpText={SETTINGS_HELP.profile}
                    disabled={breakBusy}
                    optionA={{
                        label: 'نمایش',
                        active: !profileHidden,
                        onSelect: () => updateBreak(false),
                    }}
                    optionB={{
                        label: 'مخفی',
                        active: profileHidden,
                        onSelect: () => updateBreak(true),
                    }}
                />

                <section className="st-brutal__section st-brutal__section--blocked">
                    <div className="st-brutal__section-head">
                        <SettingsHelpTip text={SETTINGS_HELP.blocked} />
                        <h2 className="st-brutal__section-title">کاربران مسدود</h2>
                    </div>
                    <div className="st-brutal__panel st-brutal__panel--blocked">
                        {blockedLoading && blocked.length === 0 ? (
                            <div className="st-brutal__blocked-row st-brutal__blocked-row--skeleton" aria-hidden="true" />
                        ) : blocked.length === 0 ? (
                            <p className="st-brutal__blocked-empty">کسی مسدود نیست.</p>
                        ) : (
                            <div id="blocked-list" className="st-brutal__blocked-list" role="list">
                                {blocked.map((item) => (
                                    <StBrutalBlockedRow key={item.user_id} item={item} onUnblock={onUnblock} />
                                ))}
                            </div>
                        )}
                    </div>
                </section>

                <section className="st-brutal__section st-brutal__section--danger">
                    <button
                        type="button"
                        className="st-brutal__danger-btn"
                        onClick={() => openDeleteAccount()}
                    >
                        <IconTrash width={20} height={20} />
                        <span>حذف حساب</span>
                    </button>
                    <p className="st-brutal__danger-hint">
                        حذف دائمی است و قابل بازگشت نیست.
                    </p>
                </section>
            </div>
        </section>
    );
}
