import { useEffect, useState } from 'react';
import { apiGet, apiRequest } from '@/platform/api/client';
import type { OnlineStatusVisibility } from '@/features/chat/types';
import { SettingOptionRow } from './SettingOptionRow';

export function OnlineStatusSetting() {
    const [value, setValue] = useState<OnlineStatusVisibility>('Everybody');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        let cancelled = false;
        void apiGet<{ preferences?: { online_status_visibility?: OnlineStatusVisibility } }>('/settings')
            .then((data) => {
                if (cancelled) {
                    return;
                }
                const next = data.preferences?.online_status_visibility;
                if (next === 'Everybody' || next === 'Nobody') {
                    setValue(next);
                }
            })
            .catch(() => undefined);
        return () => {
            cancelled = true;
        };
    }, []);

    const update = (next: OnlineStatusVisibility) => {
        if (next === value || busy) {
            return;
        }
        const prev = value;
        setValue(next);
        setBusy(true);
        void apiRequest('/settings', {
            method: 'PUT',
            body: JSON.stringify({ preferences: { online_status_visibility: next } }),
        })
            .catch(() => setValue(prev))
            .finally(() => setBusy(false));
    };

    return (
        <div className="settings-block">
            <h3 className="settings-block__title">چه کسانی آخرین بازدید و آنلاین بودن شما را ببینند؟</h3>
            <div className="settings-block__card surface">
                <SettingOptionRow
                    label="همه"
                    selected={value === 'Everybody'}
                    onSelect={() => update('Everybody')}
                    disabled={busy}
                />
                <SettingOptionRow
                    label="هیچ‌کس"
                    selected={value === 'Nobody'}
                    onSelect={() => update('Nobody')}
                    disabled={busy}
                />
            </div>
            <p className="settings-block__hint">
                {value === 'Everybody'
                    ? 'دیگران می‌توانند ببینند آنلاین هستید و آخرین بازدید دقیق شما را ببینند.'
                    : 'وضعیت آنلاین مخفی می‌شود و دیگران فقط بازه تقریبی آخرین بازدید را می‌بینند.'}
            </p>
        </div>
    );
}
