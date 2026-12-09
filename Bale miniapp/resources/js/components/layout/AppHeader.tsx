import { useStrangerStore } from '@/features/stranger/state/strangerStore';

export function AppHeader() {
    const headerTitle = useStrangerStore((s) => s.headerTitle);

    return (
        <header className="app-header">
            <div className="app-header__row">
                <span className="header-spacer" aria-hidden="true" />
                <span className="header-title">{headerTitle}</span>
                <span className="header-spacer" aria-hidden="true" />
            </div>
        </header>
    );
}
