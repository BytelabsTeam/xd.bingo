import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import type { DiscoveryViewMode } from '@/features/stranger/state/strangerStore';
import { SettingOptionRow } from './SettingOptionRow';

export function DiscoveryViewSetting() {
    const mode = useStrangerStore((s) => s.discoveryViewMode);
    const setMode = useStrangerStore((s) => s.setDiscoveryViewMode);

    const onChange = (next: DiscoveryViewMode) => {
        if (next !== mode) {
            setMode(next);
        }
    };

    return (
        <div className="settings-block">
            <div className="settings-block__card surface">
                <SettingOptionRow
                    label="کارتی"
                    selected={mode === 'card'}
                    onSelect={() => onChange('card')}
                />
                <SettingOptionRow
                    label="شبکه‌ای"
                    selected={mode === 'grid'}
                    onSelect={() => onChange('grid')}
                />
            </div>
            <p className="settings-block__hint">
                {mode === 'card'
                    ? 'در تب کشف، هر بار یک پروفایل کامل نمایش داده می‌شود.'
                    : 'در تب کشف، چند پروفایل هم‌زمان در شبکه دیده می‌شوند. فقط روی نمای شما اثر دارد.'}
            </p>
        </div>
    );
}
