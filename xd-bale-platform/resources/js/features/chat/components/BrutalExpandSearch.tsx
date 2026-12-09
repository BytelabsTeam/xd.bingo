import { useEffect, useRef } from 'react';
import { IconClose, IconSearch } from '@/components/ui/AppIcon';

type BrutalExpandSearchProps = {
    open: boolean;
    value: string;
    onOpen: () => void;
    onClose: () => void;
    onChange: (value: string) => void;
    placeholder?: string;
    /** Collapse expands toward the end (right in LTR) — use in chat thread header. */
    expandToward?: 'start' | 'end';
    className?: string;
    openAriaLabel?: string;
    closeAriaLabel?: string;
    inputAriaLabel?: string;
};

export function BrutalExpandSearch({
    open,
    value,
    onOpen,
    onClose,
    onChange,
    placeholder = 'جستجو…',
    expandToward = 'start',
    className = '',
    openAriaLabel = 'جستجو',
    closeAriaLabel = 'بستن جستجو',
    inputAriaLabel = 'جستجو',
}: BrutalExpandSearchProps) {
    const inputRef = useRef<HTMLInputElement>(null);
    const rootRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) {
            return;
        }
        const id = window.requestAnimationFrame(() => {
            inputRef.current?.focus();
            // Kick width transition after paint so expand animates from collapsed size.
            rootRef.current?.classList.add('is-expanded');
        });
        return () => {
            window.cancelAnimationFrame(id);
            rootRef.current?.classList.remove('is-expanded');
        };
    }, [open]);

    const rootClass = [
        'brutal-expand-search',
        expandToward === 'end' ? 'brutal-expand-search--toward-end' : 'brutal-expand-search--toward-start',
        open ? 'is-open' : '',
        className,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <div ref={rootRef} className={rootClass} data-open={open ? 'true' : 'false'}>
            <button
                type="button"
                className="brutal-expand-search__trigger"
                aria-label={openAriaLabel}
                aria-expanded={open}
                tabIndex={open ? -1 : 0}
                onClick={onOpen}
            >
                <IconSearch width={20} height={20} />
            </button>

            <div className="brutal-expand-search__field" role="search" aria-hidden={!open}>
                <IconSearch
                    width={18}
                    height={18}
                    className="brutal-expand-search__icon"
                    aria-hidden="true"
                />
                <input
                    ref={inputRef}
                    type="search"
                    className="brutal-expand-search__input"
                    placeholder={placeholder}
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    aria-label={inputAriaLabel}
                    tabIndex={open ? 0 : -1}
                    enterKeyHint="search"
                    autoComplete="off"
                    autoCorrect="off"
                    spellCheck={false}
                />
                <button
                    type="button"
                    className="brutal-expand-search__close"
                    aria-label={closeAriaLabel}
                    tabIndex={open ? 0 : -1}
                    onClick={onClose}
                >
                    <IconClose width={16} height={16} />
                </button>
            </div>
        </div>
    );
}
