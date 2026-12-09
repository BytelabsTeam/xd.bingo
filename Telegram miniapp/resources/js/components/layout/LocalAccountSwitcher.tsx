import { useCallback, useEffect, useRef, useState } from 'react';
import { clearAuthToken, setToken } from '@/platform/api/client';
import { DEV_ACCOUNT_SWITCH_URL, routes } from '@/platform/api/endpoints';
import { resetClientSessionState } from '@/platform/lib/sessionReset';
import {
    getDevTelegramUserId,
    isTelegramMockMode,
    setDevTelegramUserId,
} from '@/platform/telegram/mockTelegramWebApp';

type SwitchMode = 'telegram' | 'core';

type AccountSwitchResponse = {
    success?: boolean;
    data?: {
        external_user_id?: string;
        token?: string;
        member?: {
            id?: number;
            onboarding_completed?: boolean;
            display_name?: string | null;
        };
    };
    message?: string;
};

const DEV_CORE_USER_KEY = 'miniapp_dev_core_user_id';
const QUERY_APPLIED_KEY = 'miniapp_dev_query_switch_done';

function stripDevQueryParams(): void {
    const url = new URL(window.location.href);
    let changed = false;
    for (const key of ['dev_tg', 'dev_core']) {
        if (url.searchParams.has(key)) {
            url.searchParams.delete(key);
            changed = true;
        }
    }
    if (changed) {
        window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`);
    }
}

async function switchViaApi(type: SwitchMode, id: string): Promise<NonNullable<AccountSwitchResponse['data']>> {
    const res = await fetch(DEV_ACCOUNT_SWITCH_URL, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({ type, id: type === 'core' ? Number(id) : id }),
    });

    const json = (await res.json().catch(() => ({}))) as AccountSwitchResponse;
    if (!res.ok || json.success === false) {
        throw new Error(json.message || `تعویض اکانت ناموفق بود (HTTP ${res.status}).`);
    }

    if (!json.data || typeof json.data !== 'object') {
        throw new Error('پاسخ account-switch خالی بود.');
    }

    return json.data;
}

function persistCoreUserId(coreUserId: string | null): void {
    if (coreUserId) {
        sessionStorage.setItem(DEV_CORE_USER_KEY, coreUserId);
    } else {
        sessionStorage.removeItem(DEV_CORE_USER_KEY);
    }
}

function applyTelegramIdentity(externalUserId: string, token?: string, coreUserId?: string | null): void {
    setDevTelegramUserId(externalUserId);
    persistCoreUserId(coreUserId ?? null);
    if (token) {
        setToken(token, externalUserId);
    } else {
        clearAuthToken();
    }
    resetClientSessionState();
    // Always land on stranger-chat — reloading /miniapp/onboarding would keep an
    // already-completed Core member stuck in the onboarding shell.
    window.location.assign(routes.strangerChat);
}

export function LocalAccountSwitcher() {
    const [open, setOpen] = useState(false);
    const [mode, setMode] = useState<SwitchMode>('core');
    const [value, setValue] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [status, setStatus] = useState('');
    const [currentId, setCurrentId] = useState(() => getDevTelegramUserId());
    const [coreUserId, setCoreUserId] = useState(() => sessionStorage.getItem(DEV_CORE_USER_KEY) || '');
    const queryHandled = useRef(false);

    const applySwitch = useCallback(async (nextMode: SwitchMode, rawId: string) => {
        const id = rawId.trim();
        if (!id) {
            setError('آیدی را وارد کنید.');
            return;
        }
        if (!/^\d+$/.test(id)) {
            setError('آیدی باید عددی باشد.');
            return;
        }

        setBusy(true);
        setError('');
        setStatus(nextMode === 'core' ? 'در حال لینک به Core…' : 'در حال تعویض Telegram id…');

        try {
            if (nextMode === 'telegram') {
                const data = await switchViaApi('telegram', id);
                const externalUserId = data.external_user_id?.trim() ?? '';
                if (!externalUserId) {
                    throw new Error('پاسخ سرور external_user_id نداشت.');
                }
                setStatus(`TG ${externalUserId} → stranger-chat…`);
                applyTelegramIdentity(externalUserId);
                return;
            }

            const data = await switchViaApi('core', id);
            const externalUserId = data.external_user_id?.trim() ?? '';
            const token = data.token?.trim() ?? '';
            const memberId = data.member?.id;
            if (!externalUserId || !token) {
                throw new Error(
                    `پاسخ ناقص بود (tg=${externalUserId || '—'}, token=${token ? 'yes' : 'no'}).`,
                );
            }
            if (memberId != null && Number(memberId) !== Number(id)) {
                throw new Error(`Core user mismatch: خواسته ${id}، گرفته ${memberId}.`);
            }

            const name = data.member?.display_name || `user #${id}`;
            const onboarded = data.member?.onboarding_completed === true ? 'onboarded' : 'needs onboarding';
            setStatus(`Core #${id} (${name}, ${onboarded}) → TG ${externalUserId}`);
            applyTelegramIdentity(externalUserId, token, id);
        } catch (err) {
            setBusy(false);
            setStatus('');
            setError(err instanceof Error ? err.message : 'تعویض اکانت ناموفق بود.');
        }
    }, []);

    useEffect(() => {
        if (!isTelegramMockMode() || queryHandled.current) {
            return;
        }

        const params = new URLSearchParams(window.location.search);
        const tg = params.get('dev_tg')?.trim() ?? '';
        const core = params.get('dev_core')?.trim() ?? '';
        if (!tg && !core) {
            return;
        }

        // Avoid double-fire under React StrictMode.
        if (sessionStorage.getItem(QUERY_APPLIED_KEY) === `${core || ''}|${tg || ''}`) {
            stripDevQueryParams();
            return;
        }

        queryHandled.current = true;
        sessionStorage.setItem(QUERY_APPLIED_KEY, `${core || ''}|${tg || ''}`);
        stripDevQueryParams();
        void applySwitch(core ? 'core' : 'telegram', core || tg);
    }, [applySwitch]);

    if (!isTelegramMockMode()) {
        return null;
    }

    function handleRandom(): void {
        const newId = String(Math.floor(Math.random() * 9_000_000_000) + 1_000_000_000);
        setMode('telegram');
        setValue(newId);
        void applySwitch('telegram', newId);
    }

    return (
        <div className={`local-acct-switch${open ? ' local-acct-switch--open' : ''}`}>
            <button
                type="button"
                className="local-acct-switch__fab"
                onClick={() => {
                    setOpen((v) => !v);
                    setCurrentId(getDevTelegramUserId());
                    setCoreUserId(sessionStorage.getItem(DEV_CORE_USER_KEY) || '');
                    setError('');
                    setStatus('');
                }}
                title="تعویض اکانت لوکال"
            >
                Acc
            </button>

            {open ? (
                <div className="local-acct-switch__panel" role="dialog" aria-label="Local account switcher">
                    <div className="local-acct-switch__head">
                        <strong>Local account</strong>
                        <button type="button" className="local-acct-switch__close" onClick={() => setOpen(false)}>
                            ×
                        </button>
                    </div>

                    <p className="local-acct-switch__current" dir="ltr">
                        TG: {currentId}
                        {coreUserId ? ` · Core: ${coreUserId}` : ''}
                    </p>

                    <div className="local-acct-switch__modes">
                        <button
                            type="button"
                            className={`local-acct-switch__mode${mode === 'core' ? ' local-acct-switch__mode--active' : ''}`}
                            onClick={() => setMode('core')}
                            disabled={busy}
                        >
                            Core user id
                        </button>
                        <button
                            type="button"
                            className={`local-acct-switch__mode${mode === 'telegram' ? ' local-acct-switch__mode--active' : ''}`}
                            onClick={() => setMode('telegram')}
                            disabled={busy}
                        >
                            Telegram chat id
                        </button>
                    </div>

                    <p className="local-acct-switch__hint">
                        {mode === 'core'
                            ? 'users.id از Core/وب — Telegram لینک می‌شود و onboarding رد می‌شود.'
                            : 'external_user_id تلگرام — اگر اکانت جدید باشد onboarding می‌خواهد.'}
                    </p>

                    <input
                        className="local-acct-switch__input"
                        dir="ltr"
                        inputMode="numeric"
                        placeholder={mode === 'core' ? 'e.g. 1' : 'e.g. 123456789'}
                        value={value}
                        disabled={busy}
                        onChange={(e) => setValue(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                void applySwitch(mode, value);
                            }
                        }}
                    />

                    {status ? <p className="local-acct-switch__status" dir="ltr">{status}</p> : null}
                    {error ? <p className="local-acct-switch__error">{error}</p> : null}

                    <div className="local-acct-switch__actions">
                        <button
                            type="button"
                            className="local-acct-switch__apply"
                            disabled={busy}
                            onClick={() => void applySwitch(mode, value)}
                        >
                            {busy ? '…' : 'Apply'}
                        </button>
                        <button
                            type="button"
                            className="local-acct-switch__random"
                            disabled={busy}
                            onClick={handleRandom}
                        >
                            Random TG
                        </button>
                    </div>
                </div>
            ) : null}
        </div>
    );
}
