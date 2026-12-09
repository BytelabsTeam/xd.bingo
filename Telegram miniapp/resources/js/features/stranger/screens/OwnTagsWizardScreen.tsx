import { useEffect, useState, useSyncExternalStore } from 'react';
import { IconChevronLeft } from '@/components/ui/AppIcon';
import {
    categoryHint,
    categoryLabel,
    finishOwnTagsWizard,
    getCurrentCategorySelectedCount,
    getOwnTagsWizardState,
    goOwnTagsStep,
    subscribeOwnTagsWizard,
    toggleOwnTagSelection,
} from '@/features/stranger/controllers/ownTagsController';
import { goBack } from '@/features/stranger/controllers/navigationController';
import type { OwnTag } from '@/platform/api/types';

function useOwnTagsWizard() {
    return useSyncExternalStore(subscribeOwnTagsWizard, getOwnTagsWizardState, getOwnTagsWizardState);
}

function TagChip({
    tag,
    on,
    disabled,
}: {
    tag: OwnTag;
    on: boolean;
    disabled?: boolean;
}) {
    return (
        <button
            type="button"
            className={`ot-brutal__chip${on ? ' ot-brutal__chip--on' : ''}${disabled ? ' ot-brutal__chip--disabled' : ''}`}
            aria-pressed={on}
            disabled={disabled}
            onClick={() => {
                if (!disabled) {
                    toggleOwnTagSelection(tag);
                }
            }}
        >
            {tag.name}
        </button>
    );
}

export function OwnTagsWizardScreen() {
    const state = useOwnTagsWizard();
    const [enterKey, setEnterKey] = useState(0);

    useEffect(() => {
        setEnterKey((k) => k + 1);
    }, [state.stepIndex]);

    const total = state.categories.length || 1;
    const category = state.categories[state.stepIndex] || '';
    const selectedSet = new Set(state.selectedIds);
    const isLast = state.stepIndex >= total - 1;
    const hasGroups = state.stepGroups.length > 0;
    const categorySelectedCount = getCurrentCategorySelectedCount();
    const atCap = categorySelectedCount >= state.maxPerCategory;
    const fillPct = Math.min(100, Math.round((categorySelectedCount / Math.max(1, state.maxPerCategory)) * 100));
    const showCategoryCounter = !hasGroups && category !== 'Appearance';

    const isEmpty = hasGroups
        ? state.stepGroups.every((g) => g.tags.length === 0)
        : state.stepTags.length === 0;

    return (
        <section id="section-own-tags" className="screen active own-tags-screen own-tags-screen--brutal">
            <div className="ot-brutal">
                <header className="ot-brutal__header">
                    <button
                        type="button"
                        className="ot-brutal__icon-btn"
                        aria-label="بازگشت"
                        onClick={() => goBack()}
                    >
                        <IconChevronLeft width={22} height={22} />
                    </button>
                    <h1 className="ot-brutal__title">تگ‌های من</h1>
                    <span className="ot-brutal__step-badge" aria-hidden="true">
                        {(state.stepIndex + 1).toLocaleString('fa-IR')}/{total.toLocaleString('fa-IR')}
                    </span>
                </header>

                <div
                    className="ot-brutal__progress"
                    role="progressbar"
                    aria-valuenow={state.stepIndex + 1}
                    aria-valuemin={1}
                    aria-valuemax={total}
                >
                    {state.categories.map((cat, i) => (
                        <span
                            key={cat}
                            className={
                                `ot-brutal__progress-seg${
                                    i < state.stepIndex ? ' ot-brutal__progress-seg--done' : ''
                                }${i === state.stepIndex ? ' ot-brutal__progress-seg--active' : ''}`
                            }
                        />
                    ))}
                </div>

                <div className="ot-brutal__intro">
                    <h2 className="ot-brutal__cat">{categoryLabel(category)}</h2>
                    <p className="ot-brutal__hint">{categoryHint(category)}</p>
                </div>

                <div className="ot-brutal__body" key={enterKey}>
                    {state.loading ? (
                        <div className="ot-brutal__status">در حال بارگذاری…</div>
                    ) : isEmpty ? (
                        <div className="ot-brutal__status">فعلاً ویژگی‌ای در این دسته نیست.</div>
                    ) : hasGroups ? (
                        <div className="ot-brutal__sections">
                            {state.stepGroups.map((group) => {
                                const selectedInGroup = group.tags.reduce(
                                    (n, t) => n + (selectedSet.has(t.id) ? 1 : 0),
                                    0,
                                );
                                const minNeeded = group.is_required
                                    ? Math.max(1, group.min_selections)
                                    : group.min_selections;
                                const isComplete = selectedInGroup >= minNeeded
                                    && selectedInGroup <= group.max_selections;
                                const isMulti = group.selection_mode === 'multi' && group.max_selections > 1;
                                const hint = isMulti
                                    ? `${selectedInGroup.toLocaleString('fa-IR')} از ${group.max_selections.toLocaleString('fa-IR')}`
                                    : (group.is_required ? 'یک مورد' : 'اختیاری');

                                return (
                                    <section
                                        key={group.slug}
                                        className={`ot-brutal__section${isComplete ? ' ot-brutal__section--done' : ''}`}
                                    >
                                        <div className="ot-brutal__section-head">
                                            <div className="ot-brutal__section-heading">
                                                <h3 className="ot-brutal__section-title">{group.name}</h3>
                                                <span className="ot-brutal__section-hint">{hint}</span>
                                            </div>
                                            {isComplete ? (
                                                <span className="ot-brutal__section-check" aria-hidden="true" />
                                            ) : null}
                                        </div>
                                        <div className="ot-brutal__grid ot-brutal__grid--section">
                                            {group.tags.map((tag) => {
                                                const on = selectedSet.has(tag.id);
                                                const disabled = !on
                                                    && group.selection_mode === 'multi'
                                                    && selectedInGroup >= group.max_selections;
                                                return (
                                                    <TagChip
                                                        key={tag.id}
                                                        tag={tag}
                                                        on={on}
                                                        disabled={disabled}
                                                    />
                                                );
                                            })}
                                        </div>
                                    </section>
                                );
                            })}
                        </div>
                    ) : (
                        <div className="ot-brutal__grid">
                            {state.stepTags.map((tag) => {
                                const on = selectedSet.has(tag.id);
                                const disabled = !on && atCap;
                                return (
                                    <TagChip
                                        key={tag.id}
                                        tag={tag}
                                        on={on}
                                        disabled={disabled}
                                    />
                                );
                            })}
                        </div>
                    )}
                </div>

                <footer className="ot-brutal__footer">
                    {showCategoryCounter ? (
                        <div className={`ot-brutal__counter${atCap ? ' ot-brutal__counter--full' : ''}`}>
                            <span>
                                انتخاب‌شده {categorySelectedCount.toLocaleString('fa-IR')} از {state.maxPerCategory.toLocaleString('fa-IR')}
                            </span>
                            <div className="ot-brutal__counter-bar" aria-hidden="true">
                                <div className="ot-brutal__counter-fill" style={{ width: `${fillPct}%` }} />
                            </div>
                        </div>
                    ) : null}
                    <div className="ot-brutal__actions">
                        <button
                            type="button"
                            className="ot-brutal__btn ot-brutal__btn--ghost"
                            onClick={() => {
                                if (state.stepIndex === 0) {
                                    goBack();
                                    return;
                                }
                                void goOwnTagsStep(-1);
                            }}
                        >
                            قبلی
                        </button>
                        {isLast ? (
                            <button
                                type="button"
                                className="ot-brutal__btn ot-brutal__btn--primary"
                                onClick={() => {
                                    void finishOwnTagsWizard();
                                }}
                            >
                                تأیید و بازگشت
                            </button>
                        ) : (
                            <button
                                type="button"
                                className="ot-brutal__btn ot-brutal__btn--primary"
                                onClick={() => {
                                    void goOwnTagsStep(1);
                                }}
                            >
                                بعدی
                            </button>
                        )}
                    </div>
                </footer>
            </div>
        </section>
    );
}
