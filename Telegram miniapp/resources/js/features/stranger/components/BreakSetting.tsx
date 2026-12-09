import { useEffect, useState } from 'react';
import { apiGet, apiRequest } from '@/platform/api/client';
import { useStrangerStore } from '../state/strangerStore';
import { SettingOptionRow } from './SettingOptionRow';

export function BreakSetting() {
    const cachedProfile = useStrangerStore((s) => s.cachedProfile);
    const setCachedProfile = useStrangerStore((s) => s.setCachedProfile);
    const [value, setValue] = useState(Boolean(cachedProfile?.break_enabled));
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        let cancelled = false;
        void apiGet<{ preferences?: { break_enabled?: boolean } }>('/settings')
            .then((data) => {
                if (cancelled) {
                    return;
                }
                if (typeof data.preferences?.break_enabled === 'boolean') {
                    setValue(data.preferences.break_enabled);
                }
            })
            .catch(() => undefined);
        return () => {
            cancelled = true;
        };
    }, []);

    useEffect(() => {
        if (typeof cachedProfile?.break_enabled === 'boolean') {
            setValue(cachedProfile.break_enabled);
        }
    }, [cachedProfile?.break_enabled]);

    const update = (next: boolean) => {
        if (next === value || busy) {
            return;
        }
        const prev = value;
        setValue(next);
        setBusy(true);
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
            .catch(() => setValue(prev))
            .finally(() => setBusy(false));
    };

    return (
        <div className="settings-block">
            <h3 className="settings-block__title">استراحت از آشنایی</h3>
            <div className="settings-block__card surface">
                <SettingOptionRow
                    label="خاموش"
                    selected={!value}
                    onSelect={() => update(false)}
                    disabled={busy}
                />
                <SettingOptionRow
                    label="روشن"
                    selected={value}
                    onSelect={() => update(true)}
                    disabled={busy}
                />
            </div>
            <p className="settings-block__hint">
                {value
                    ? 'تا وقتی روشن باشد در لیست کشف، جستجو و مچ هوشمند دیده نمی‌شوید. چت‌های فعلی ادامه دارند.'
                    : 'با روشن کردن، موقتاً از لیست کشف، جستجو و مچ هوشمند خارج می‌شوید.'}
            </p>
        </div>
    );
}
