import { useEffect, useMemo, useRef, useState } from 'react';
import {
    getCompletionChecklist,
    type CompletionChecklistItem,
} from '@/features/stranger/controllers/editProfileController';
import { useStrangerStore } from '../state/strangerStore';

function toFaDigits(value: number): string {
    return value.toLocaleString('fa-IR');
}

function scrollToField(selector: string): void {
    const target = document.querySelector(selector);
    if (!(target instanceof HTMLElement)) {
        return;
    }

    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    target.classList.add('edit-field-highlight');
    window.setTimeout(() => {
        target.classList.remove('edit-field-highlight');
    }, 1200);
}

type ChecklistProps = {
    items: CompletionChecklistItem[];
};

function ChecklistBody({ items }: ChecklistProps) {
    const doneCount = items.filter((item) => item.done).length;
    const total = items.length;
    const progressPct = total === 0 ? 0 : Math.round((doneCount / total) * 100);
    const allFilled = total > 0 && doneCount === total;
    const requiredDone = items.filter((item) => item.required).every((item) => item.done);
    const remaining = total - doneCount;
    const prevDoneRef = useRef<Set<string>>(new Set(items.filter((i) => i.done).map((i) => i.id)));
    const [justCompleted, setJustCompleted] = useState<Set<string>>(new Set());

    useEffect(() => {
        const prev = prevDoneRef.current;
        const newlyDone = new Set<string>();
        for (const item of items) {
            if (item.done && !prev.has(item.id)) {
                newlyDone.add(item.id);
            }
        }
        prevDoneRef.current = new Set(items.filter((i) => i.done).map((i) => i.id));
        if (newlyDone.size === 0) {
            return;
        }
        setJustCompleted(newlyDone);
        const timer = window.setTimeout(() => setJustCompleted(new Set()), 700);
        return () => window.clearTimeout(timer);
    }, [items]);

    const title = allFilled
        ? 'پروفایلت کامله'
        : requiredDone
            ? 'نزدیک به ۱۰۰٪'
            : 'تکمیل پروفایل';
    const subtitle = allFilled
        ? 'همه فیلدهای ویرایش پر شده'
        : requiredDone
            ? `${toFaDigits(remaining)} مورد اختیاری مونده تا ۱۰۰٪`
            : remaining === 1
                ? 'فقط یک مورد دیگه مونده'
                : `${toFaDigits(remaining)} مورد دیگه مونده`;

    return (
        <div
            className={`profile-completion-checklist${requiredDone ? ' profile-completion-checklist--ready' : ''}${allFilled ? ' profile-completion-checklist--full' : ''}`}
            role="status"
            aria-live="polite"
            aria-atomic="true"
        >
            <div className="profile-completion-checklist__head">
                <div className="profile-completion-checklist__titles">
                    <p className="profile-completion-checklist__title">{title}</p>
                    <p className="profile-completion-checklist__subtitle">{subtitle}</p>
                </div>
                <span className="profile-completion-checklist__counter" aria-hidden="true">
                    {toFaDigits(progressPct)}
                    <span className="profile-completion-checklist__counter-sep">٪</span>
                </span>
            </div>

            <div
                className="profile-completion-checklist__track"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={progressPct}
                aria-label={`پیشرفت تکمیل پروفایل ${toFaDigits(progressPct)} درصد`}
            >
                <span
                    className="profile-completion-checklist__fill"
                    style={{ width: `${progressPct}%` }}
                />
            </div>

            <ul className="profile-completion-checklist__list">
                {items.map((item) => {
                    const justDone = justCompleted.has(item.id);
                    return (
                        <li key={item.id}>
                            <button
                                type="button"
                                className={[
                                    'profile-completion-checklist__item',
                                    item.done ? 'profile-completion-checklist__item--done' : '',
                                    justDone ? 'profile-completion-checklist__item--pop' : '',
                                ].filter(Boolean).join(' ')}
                                disabled={item.done}
                                onClick={() => {
                                    if (!item.done) {
                                        scrollToField(item.scrollSelector);
                                    }
                                }}
                                aria-label={
                                    item.done
                                        ? `${item.label} تکمیل شده`
                                        : `رفتن به ${item.label}`
                                }
                            >
                                <span className="profile-completion-checklist__check" aria-hidden="true">
                                    {item.done ? (
                                        <svg viewBox="0 0 20 20" width="12" height="12" fill="none">
                                            <path
                                                d="M4.5 10.5 8 14l7.5-8"
                                                stroke="currentColor"
                                                strokeWidth="2.2"
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                            />
                                        </svg>
                                    ) : null}
                                </span>
                                <span className="profile-completion-checklist__label">{item.label}</span>
                            </button>
                        </li>
                    );
                })}
            </ul>

            {requiredDone && !allFilled ? (
                <p className="profile-completion-checklist__ready-hint">
                    دکمه ذخیره فعاله — برای ۱۰۰٪ بقیه فیلدها رو هم پر کن
                </p>
            ) : null}
            {allFilled ? (
                <p className="profile-completion-checklist__ready-hint">
                    دکمه پایین فعال شد — بزن تا ذخیره بشه
                </p>
            ) : null}
        </div>
    );
}

export function ProfileCompletionChecklist() {
    const editForm = useStrangerStore((s) => s.editForm);
    const editPhotosCount = useStrangerStore((s) => s.editPhotos.length);
    const verified = useStrangerStore((s) => Boolean(s.cachedProfile?.is_verified));
    const moreInfo = useStrangerStore((s) => s.cachedProfile?.more_info);

    const items = useMemo(
        () => getCompletionChecklist(),
        [editForm, editPhotosCount, verified, moreInfo],
    );

    if (items.length === 0) {
        return null;
    }

    return <ChecklistBody items={items} />;
}
