import { useCallback, useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { IconCheck, IconChevronDown, IconSearch } from '@/components/ui/AppIcon';

export interface SearchableSelectOption {
    value: string;
    label: string;
}

interface SearchableSelectProps {
    label?: string;
    value: string;
    onChange: (value: string) => void;
    options: SearchableSelectOption[];
    placeholder?: string;
    searchPlaceholder?: string;
    emptyLabel?: string;
    disabled?: boolean;
    loading?: boolean;
    /** When false, hides the in-panel search field (useful for short lists). */
    searchable?: boolean;
    className?: string;
}

type PanelPlacement = 'above' | 'below';

const PANEL_GAP = 6;
const VIEWPORT_PADDING = 8;
const ESTIMATED_PANEL_HEIGHT = 300;

function normalizeQuery(text: string): string {
    return text.trim().toLowerCase();
}

function focusWithoutScroll(element: HTMLElement | null | undefined) {
    if (!element) {
        return;
    }
    try {
        element.focus({ preventScroll: true });
    } catch {
        element.focus();
    }
}

export function SearchableSelect({
    label,
    value,
    onChange,
    options,
    placeholder = 'انتخاب کنید',
    searchPlaceholder = 'جستجو…',
    emptyLabel = 'موردی پیدا نشد',
    disabled = false,
    loading = false,
    searchable = true,
    className = '',
}: SearchableSelectProps) {
    const rootRef = useRef<HTMLDivElement>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const panelRef = useRef<HTMLDivElement>(null);
    const searchRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);
    const skipScrollRef = useRef(false);
    const listboxId = useId();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [highlightIndex, setHighlightIndex] = useState(0);
    const [placement, setPlacement] = useState<PanelPlacement>('below');
    const [listMaxHeight, setListMaxHeight] = useState(220);

    const selectedOption = useMemo(
        () => options.find((option) => option.value === value) ?? null,
        [options, value],
    );

    const filteredOptions = useMemo(() => {
        const normalized = normalizeQuery(query);
        if (!normalized) {
            return options;
        }
        return options.filter((option) => option.label.toLowerCase().includes(normalized));
    }, [options, query]);

    const close = useCallback(() => {
        setOpen(false);
        setQuery('');
        setHighlightIndex(0);
        setPlacement('below');
        setListMaxHeight(220);
    }, []);

    const updatePanelPlacement = useCallback(() => {
        const trigger = triggerRef.current;
        const panel = panelRef.current;
        if (!trigger || !panel) {
            return;
        }

        const triggerRect = trigger.getBoundingClientRect();
        const panelHeight = panel.offsetHeight || ESTIMATED_PANEL_HEIGHT;
        const spaceBelow = window.innerHeight - triggerRect.bottom - VIEWPORT_PADDING;
        const spaceAbove = triggerRect.top - VIEWPORT_PADDING;
        const nextPlacement: PanelPlacement = spaceBelow < panelHeight && spaceAbove > spaceBelow
            ? 'above'
            : 'below';
        const availableSpace = nextPlacement === 'above' ? spaceAbove : spaceBelow;
        const chromeHeight = (searchable ? 48 : 0) + 24;
        const nextListMaxHeight = Math.max(120, Math.min(220, availableSpace - chromeHeight - PANEL_GAP));

        setPlacement(nextPlacement);
        setListMaxHeight(nextListMaxHeight);
    }, [searchable]);

    const selectOption = useCallback((nextValue: string) => {
        onChange(nextValue);
        close();
    }, [close, onChange]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onPointerDown = (event: MouseEvent) => {
            if (!rootRef.current?.contains(event.target as Node)) {
                close();
            }
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                close();
            }
        };

        document.addEventListener('mousedown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);
        return () => {
            document.removeEventListener('mousedown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [close, open]);

    useEffect(() => {
        if (!open) {
            return;
        }
        if (searchable) {
            focusWithoutScroll(searchRef.current);
        } else {
            focusWithoutScroll(listRef.current);
        }
    }, [open, searchable]);

    useLayoutEffect(() => {
        if (!open) {
            return;
        }

        updatePanelPlacement();
        const frame = window.requestAnimationFrame(updatePanelPlacement);
        return () => window.cancelAnimationFrame(frame);
    }, [open, filteredOptions.length, searchable, updatePanelPlacement]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onReposition = () => updatePanelPlacement();
        window.addEventListener('resize', onReposition);
        window.addEventListener('scroll', onReposition, true);
        return () => {
            window.removeEventListener('resize', onReposition);
            window.removeEventListener('scroll', onReposition, true);
        };
    }, [open, updatePanelPlacement]);

    useEffect(() => {
        if (highlightIndex >= filteredOptions.length) {
            setHighlightIndex(Math.max(filteredOptions.length - 1, 0));
        }
    }, [filteredOptions.length, highlightIndex]);

    useEffect(() => {
        if (!open || !listRef.current) {
            return;
        }
        if (skipScrollRef.current) {
            skipScrollRef.current = false;
            return;
        }
        const active = listRef.current.querySelector<HTMLElement>('[data-active="true"]');
        active?.scrollIntoView({ block: 'nearest' });
    }, [highlightIndex, open]);

    const openDropdown = useCallback(() => {
        const trigger = triggerRef.current;
        if (trigger) {
            const triggerRect = trigger.getBoundingClientRect();
            const spaceBelow = window.innerHeight - triggerRect.bottom - VIEWPORT_PADDING;
            const spaceAbove = triggerRect.top - VIEWPORT_PADDING;
            setPlacement(
                spaceBelow < ESTIMATED_PANEL_HEIGHT && spaceAbove > spaceBelow ? 'above' : 'below',
            );
        }
        skipScrollRef.current = true;
        setOpen(true);
    }, []);

    const toggleOpen = () => {
        if (disabled || loading) {
            return;
        }
        if (open) {
            close();
            return;
        }
        openDropdown();
    };

    const onTriggerKeyDown = (event: React.KeyboardEvent<HTMLButtonElement>) => {
        if (disabled || loading) {
            return;
        }
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            toggleOpen();
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            openDropdown();
        }
    };

    const onSearchKeyDown = (event: React.KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setHighlightIndex((prev) => Math.min(prev + 1, filteredOptions.length - 1));
            return;
        }
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            setHighlightIndex((prev) => Math.max(prev - 1, 0));
            return;
        }
        if (event.key === 'Enter' && filteredOptions[highlightIndex]) {
            event.preventDefault();
            selectOption(filteredOptions[highlightIndex].value);
        }
    };

    return (
        <div
            ref={rootRef}
            className={`searchable-select${open ? ' searchable-select--open' : ''}${placement === 'above' ? ' searchable-select--above' : ''}${disabled ? ' searchable-select--disabled' : ''} ${className}`.trim()}
        >
            {label ? (
                <span className="searchable-select__label">{label}</span>
            ) : null}

            <button
                ref={triggerRef}
                type="button"
                className="searchable-select__trigger"
                aria-haspopup="listbox"
                aria-expanded={open}
                aria-controls={listboxId}
                disabled={disabled || loading}
                onClick={toggleOpen}
                onKeyDown={onTriggerKeyDown}
            >
                <span className={`searchable-select__value${selectedOption ? '' : ' searchable-select__value--placeholder'}`}>
                    {loading ? 'در حال بارگذاری…' : selectedOption?.label || placeholder}
                </span>
                <IconChevronDown className="searchable-select__chevron" />
            </button>

            {open ? (
                <div
                    ref={panelRef}
                    className={`searchable-select__panel${placement === 'above' ? ' searchable-select__panel--above' : ''}`}
                >
                    {searchable ? (
                        <div className="searchable-select__search-wrap">
                            <IconSearch className="searchable-select__search-icon" />
                            <input
                                ref={searchRef}
                                type="search"
                                className="searchable-select__search"
                                value={query}
                                placeholder={searchPlaceholder}
                                onChange={(event) => {
                                    setQuery(event.target.value);
                                    setHighlightIndex(0);
                                }}
                                onKeyDown={onSearchKeyDown}
                            />
                        </div>
                    ) : null}

                    <div
                        ref={listRef}
                        id={listboxId}
                        className="searchable-select__list"
                        role="listbox"
                        style={{ maxHeight: listMaxHeight }}
                        tabIndex={searchable ? undefined : 0}
                        onKeyDown={searchable ? undefined : (event) => {
                            if (event.key === 'ArrowDown') {
                                event.preventDefault();
                                setHighlightIndex((prev) => Math.min(prev + 1, filteredOptions.length - 1));
                            } else if (event.key === 'ArrowUp') {
                                event.preventDefault();
                                setHighlightIndex((prev) => Math.max(prev - 1, 0));
                            } else if (event.key === 'Enter' && filteredOptions[highlightIndex]) {
                                event.preventDefault();
                                selectOption(filteredOptions[highlightIndex].value);
                            }
                        }}
                    >
                        {filteredOptions.length === 0 ? (
                            <p className="searchable-select__empty">{emptyLabel}</p>
                        ) : (
                            filteredOptions.map((option, index) => {
                                const selected = option.value === value;
                                const active = index === highlightIndex;
                                return (
                                    <button
                                        key={option.value || '__empty__'}
                                        type="button"
                                        role="option"
                                        aria-selected={selected}
                                        data-active={active ? 'true' : undefined}
                                        className={`searchable-select__option${selected ? ' searchable-select__option--selected' : ''}${active ? ' searchable-select__option--active' : ''}`}
                                        onMouseEnter={() => setHighlightIndex(index)}
                                        onClick={() => selectOption(option.value)}
                                    >
                                        <span className="searchable-select__option-label">{option.label}</span>
                                        {selected ? (
                                            <IconCheck className="searchable-select__option-check" />
                                        ) : null}
                                    </button>
                                );
                            })
                        )}
                    </div>
                </div>
            ) : null}
        </div>
    );
}
