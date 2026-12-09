import { useEffect, useMemo, useState, useSyncExternalStore } from 'react';
import { IconChevronDown, IconChevronLeft } from '@/components/ui/AppIcon';
import {
    confirmClearDesiredTags,
    desiredCategoryHint,
    desiredCategoryLabel,
    discardDesiredTagsAndLeave,
    dismissDesiredTagsConfirm,
    getDesiredCategorySelectedCount,
    getDesiredTagsPageState,
    isAiDesiredSource,
    isDesiredTagsDirty,
    requestClearDesiredTags,
    requestCloseDesiredTags,
    saveDesiredTags,
    saveDesiredTagsAndLeave,
    subscribeDesiredTagsPage,
    toggleDesiredTagSelection,
    visibleDesiredAppearanceGroups,
} from '@/features/stranger/controllers/desiredTagsController';
import type { OwnTag, OwnTagGroup } from '@/platform/api/types';

const PREVIEW_LIMIT = 3;

function useDesiredTagsPage() {
    return useSyncExternalStore(
        subscribeDesiredTagsPage,
        getDesiredTagsPageState,
        getDesiredTagsPageState,
    );
}

function TagChip({
    tag,
    on,
    ai,
}: {
    tag: OwnTag;
    on: boolean;
    ai?: boolean;
}) {
    return (
        <button
            type="button"
            className={
                `dt-brutal__chip${on ? ' dt-brutal__chip--on' : ''}${ai ? ' dt-brutal__chip--ai' : ''}`
            }
            aria-pressed={on}
            onClick={() => toggleDesiredTagSelection(tag)}
        >
            {tag.name}
            {ai ? (
                <span className="dt-brutal__chip-ai" title="پیشنهاد هوش مصنوعی" />
            ) : null}
        </button>
    );
}

function AppearanceRoomBody({
    groups,
    selectedSet,
    sourceById,
}: {
    groups: OwnTagGroup[];
    selectedSet: Set<number>;
    sourceById: Record<number, string>;
}) {
    return (
        <div className="dt-brutal__sections">
            {groups.map((group) => {
                const selectedInGroup = group.tags.reduce(
                    (n, t) => n + (selectedSet.has(t.id) ? 1 : 0),
                    0,
                );
                return (
                    <div key={group.slug} className="dt-brutal__section">
                        <div className="dt-brutal__section-head">
                            <h3 className="dt-brutal__section-title">{group.name}</h3>
                            {selectedInGroup === 0 ? (
                                <span className="dt-brutal__section-hint">فرقی نداره</span>
                            ) : (
                                <span className="dt-brutal__section-count">
                                    {selectedInGroup.toLocaleString('fa-IR')}
                                </span>
                            )}
                        </div>
                        <div className="dt-brutal__grid">
                            {group.tags.map((tag) => {
                                const on = selectedSet.has(tag.id);
                                return (
                                    <TagChip
                                        key={tag.id}
                                        tag={tag}
                                        on={on}
                                        ai={isAiDesiredSource(sourceById[tag.id] ?? tag.source)}
                                    />
                                );
                            })}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

function FlatRoomBody({
    tags,
    selectedSet,
    sourceById,
}: {
    tags: OwnTag[];
    selectedSet: Set<number>;
    sourceById: Record<number, string>;
}) {
    if (tags.length === 0) {
        return (
            <div className="dt-brutal__status dt-brutal__status--inline">
                فعلاً موردی در این دسته نیست.
            </div>
        );
    }

    return (
        <div className="dt-brutal__grid">
            {tags.map((tag) => {
                const on = selectedSet.has(tag.id);
                return (
                    <TagChip
                        key={tag.id}
                        tag={tag}
                        on={on}
                        ai={isAiDesiredSource(sourceById[tag.id] ?? tag.source)}
                    />
                );
            })}
        </div>
    );
}

export function DesiredTagsScreen() {
    const state = useDesiredTagsPage();
    const selectedSet = useMemo(() => new Set(state.selectedIds), [state.selectedIds]);
    const dirty = isDesiredTagsDirty();
    const groups = visibleDesiredAppearanceGroups();
    const [openCategory, setOpenCategory] = useState<string | null>(null);
    const [seededOpen, setSeededOpen] = useState(false);

    useEffect(() => {
        if (state.loading || seededOpen) {
            return;
        }
        const firstWithSelection = state.categories.find(
            (category) => getDesiredCategorySelectedCount(category) > 0,
        );
        setOpenCategory(firstWithSelection ?? null);
        setSeededOpen(true);
    }, [state.loading, state.categories, seededOpen]);

    const toggleRoom = (category: string) => {
        setOpenCategory((current) => {
            const next = current === category ? null : category;
            if (next) {
                requestAnimationFrame(() => {
                    document
                        .querySelector(`[data-dt-cat="${next}"]`)
                        ?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            }
            return next;
        });
    };

    return (
        <section
            id="section-desired-tags"
            className="screen active desired-tags-screen desired-tags-screen--brutal"
        >
            <div className="dt-brutal">
                <header className="dt-brutal__header">
                    <button
                        type="button"
                        className="dt-brutal__icon-btn"
                        aria-label="بازگشت"
                        onClick={() => requestCloseDesiredTags()}
                    >
                        <IconChevronLeft width={22} height={22} />
                    </button>
                    <h1 className="dt-brutal__title">ترجیحات پارتنر</h1>
                    <span className="dt-brutal__header-spacer" aria-hidden="true" />
                </header>

                <div className="dt-brutal__intro">
                    <h2 className="dt-brutal__intro-title">دنبال چه پارتنری هستی؟</h2>
                    <p className="dt-brutal__intro-copy">
                        هر بخشی که برات مهمه رو باز کن و تگ بزن. اگه فرقی نداره، خالی بذار.
                        اینا فقط به مچینگ کمک می‌کنن و روی پروفایلت دیده نمی‌شن.
                    </p>
                </div>

                <div className="dt-brutal__body">
                    {state.loading ? (
                        <div className="dt-brutal__status">در حال بارگذاری…</div>
                    ) : (
                        <div className="dt-brutal__rooms">
                            {state.categories.map((category) => {
                                const open = openCategory === category;
                                const selectedTagsInCat = (
                                    category === 'Appearance' && groups.length > 0
                                        ? groups.flatMap((g) => g.tags)
                                        : state.tagsByCategory[category] ?? []
                                ).filter((tag) => selectedSet.has(tag.id));
                                const count = selectedTagsInCat.length;
                                const preview = selectedTagsInCat.slice(0, PREVIEW_LIMIT);
                                const hasMore = count > PREVIEW_LIMIT;
                                const panelId = `dt-room-panel-${category}`;
                                const triggerId = `dt-room-trigger-${category}`;

                                return (
                                    <section
                                        key={category}
                                        className={
                                            `dt-brutal__room${open ? ' dt-brutal__room--open' : ''}${
                                                count > 0 ? ' dt-brutal__room--filled' : ''
                                            }`
                                        }
                                        data-dt-cat={category}
                                    >
                                        <button
                                            type="button"
                                            id={triggerId}
                                            className="dt-brutal__room-head"
                                            aria-expanded={open}
                                            aria-controls={panelId}
                                            onClick={() => toggleRoom(category)}
                                        >
                                            <div className="dt-brutal__room-copy">
                                                <div className="dt-brutal__room-title-row">
                                                    <h2 className="dt-brutal__room-title">
                                                        {desiredCategoryLabel(category)}
                                                    </h2>
                                                    {count > 0 ? (
                                                        <span className="dt-brutal__room-badge">
                                                            {count.toLocaleString('fa-IR')}
                                                        </span>
                                                    ) : (
                                                        <span className="dt-brutal__room-empty">
                                                            فرقی نداره
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="dt-brutal__room-hint">
                                                    {desiredCategoryHint(category)}
                                                </p>
                                                {!open && preview.length > 0 ? (
                                                    <div className="dt-brutal__room-preview">
                                                        {preview.map((tag) => (
                                                            <span
                                                                key={tag.id}
                                                                className="dt-brutal__preview-chip"
                                                            >
                                                                {tag.name}
                                                            </span>
                                                        ))}
                                                        {hasMore ? (
                                                            <span className="dt-brutal__preview-more">
                                                                +
                                                                {(count - PREVIEW_LIMIT).toLocaleString(
                                                                    'fa-IR',
                                                                )}
                                                            </span>
                                                        ) : null}
                                                    </div>
                                                ) : null}
                                            </div>
                                            <span
                                                className={
                                                    `dt-brutal__room-chevron${
                                                        open ? ' dt-brutal__room-chevron--open' : ''
                                                    }`
                                                }
                                                aria-hidden="true"
                                            >
                                                <IconChevronDown width={18} height={18} />
                                            </span>
                                        </button>

                                        {open ? (
                                            <div
                                                id={panelId}
                                                className="dt-brutal__room-body"
                                                role="region"
                                                aria-labelledby={triggerId}
                                            >
                                                {category === 'Appearance' && groups.length > 0 ? (
                                                    <AppearanceRoomBody
                                                        groups={groups}
                                                        selectedSet={selectedSet}
                                                        sourceById={state.sourceById}
                                                    />
                                                ) : (
                                                    <FlatRoomBody
                                                        tags={state.tagsByCategory[category] ?? []}
                                                        selectedSet={selectedSet}
                                                        sourceById={state.sourceById}
                                                    />
                                                )}
                                            </div>
                                        ) : null}
                                    </section>
                                );
                            })}
                        </div>
                    )}
                </div>

                <footer className="dt-brutal__footer">
                    <div className="dt-brutal__actions">
                        <button
                            type="button"
                            className="dt-brutal__btn dt-brutal__btn--ghost"
                            disabled={state.selectedIds.length === 0 || state.saving}
                            onClick={() => requestClearDesiredTags()}
                        >
                            پاک کردن همه
                        </button>
                        <button
                            type="button"
                            className="dt-brutal__btn dt-brutal__btn--primary"
                            disabled={!dirty || state.saving || state.loading}
                            onClick={() => {
                                void saveDesiredTags();
                            }}
                        >
                            {state.saving ? 'در حال ذخیره…' : 'ذخیره ترجیحات'}
                        </button>
                    </div>
                </footer>
            </div>

            {state.confirm === 'leave' ? (
                <div
                    className="dt-brutal__modal"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="dt-leave-title"
                    onClick={(e) => {
                        if (e.target === e.currentTarget) {
                            dismissDesiredTagsConfirm();
                        }
                    }}
                >
                    <div className="dt-brutal__modal-card">
                        <h2 id="dt-leave-title" className="dt-brutal__modal-title">
                            تغییراتی که دادی ذخیره بشه؟
                        </h2>
                        <p className="dt-brutal__modal-copy">
                            اگر ذخیره نکنی، انتخاب‌های این صفحه برمی‌گرده به حالت قبلی.
                        </p>
                        <div className="dt-brutal__modal-actions">
                            <button
                                type="button"
                                className="dt-brutal__btn dt-brutal__btn--primary"
                                disabled={state.saving}
                                onClick={() => {
                                    void saveDesiredTagsAndLeave();
                                }}
                            >
                                ذخیره
                            </button>
                            <button
                                type="button"
                                className="dt-brutal__btn dt-brutal__btn--ghost"
                                disabled={state.saving}
                                onClick={() => discardDesiredTagsAndLeave()}
                            >
                                دور ریختن
                            </button>
                        </div>
                    </div>
                </div>
            ) : null}

            {state.confirm === 'clear' ? (
                <div
                    className="dt-brutal__modal"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="dt-clear-title"
                    onClick={(e) => {
                        if (e.target === e.currentTarget) {
                            dismissDesiredTagsConfirm();
                        }
                    }}
                >
                    <div className="dt-brutal__modal-card">
                        <h2 id="dt-clear-title" className="dt-brutal__modal-title">
                            همه ترجیحات پاک بشه؟
                        </h2>
                        <p className="dt-brutal__modal-copy">
                            بعد از ذخیره، مچینگ بدون این تگ‌ها کار می‌کنه تا دوباره انتخاب کنی.
                        </p>
                        <div className="dt-brutal__modal-actions">
                            <button
                                type="button"
                                className="dt-brutal__btn dt-brutal__btn--danger"
                                onClick={() => confirmClearDesiredTags()}
                            >
                                پاک شود
                            </button>
                            <button
                                type="button"
                                className="dt-brutal__btn dt-brutal__btn--ghost"
                                onClick={() => dismissDesiredTagsConfirm()}
                            >
                                انصراف
                            </button>
                        </div>
                    </div>
                </div>
            ) : null}
        </section>
    );
}
