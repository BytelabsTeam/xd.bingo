import { useState } from 'react';
import { saveGender } from '@/features/stranger/controllers/editProfileController';
import { afterRandomSearchGenderSaved } from '@/features/stranger/controllers/randomSearchController';
import { useStrangerStore } from '../../state/strangerStore';

export function GenderModal() {
    const open = useStrangerStore((s) => s.genderModalOpen);
    const title = useStrangerStore((s) => s.genderModalTitle);
    const pendingRandomSearchAfterGender = useStrangerStore((s) => s.pendingRandomSearchAfterGender);
    const closeGenderModal = useStrangerStore((s) => s.closeGenderModal);
    const showToast = useStrangerStore((s) => s.showToast);
    const [saving, setSaving] = useState<null | 'female' | 'male'>(null);

    if (!open) {
        return null;
    }

    const handleSelect = async (gender: 'female' | 'male') => {
        if (saving) {
            return;
        }
        setSaving(gender);
        try {
            await saveGender(gender);
            if (pendingRandomSearchAfterGender) {
                await afterRandomSearchGenderSaved();
                return;
            }
            closeGenderModal();
            showToast('ذخیره شد.', 'success');
            // Defer so gender modal unmounts before the completion nudge checks store flags.
            queueMicrotask(() => {
                void import('@/features/stranger/controllers/profileCompletionNudgeController')
                    .then((m) => m.maybeShowProfileCompletionNudge());
            });
        } catch (err) {
            showToast(err instanceof Error ? err.message : 'ذخیره نشد، دوباره تلاش کن.', 'error');
        } finally {
            setSaving(null);
        }
    };

    return (
        <div id="gender-modal" className="modal-overlay open" role="dialog" aria-modal="true" aria-labelledby="gender-modal-title">
            <div className="modal-card">
                <h2 id="gender-modal-title" className="modal-title">{title}</h2>
                <p className="modal-description">این انتخاب فقط یک‌بار انجام می‌شود و در پروفایلت ذخیره می‌ماند.</p>
                <div className="gender-modal-options">
                    <button
                        type="button"
                        className="gender-option gender-option-female"
                        data-gender="female"
                        disabled={saving !== null}
                        onClick={() => handleSelect('female')}
                    >
                        {saving === 'female' ? (
                            <span className="spinner spinner--sm" aria-hidden="true" />
                        ) : (
                            <span className="gender-option-emoji" aria-hidden="true">♀</span>
                        )}
                        <span className="gender-option-label">دختر</span>
                    </button>
                    <button
                        type="button"
                        className="gender-option gender-option-male"
                        data-gender="male"
                        disabled={saving !== null}
                        onClick={() => handleSelect('male')}
                    >
                        {saving === 'male' ? (
                            <span className="spinner spinner--sm" aria-hidden="true" />
                        ) : (
                            <span className="gender-option-emoji" aria-hidden="true">♂</span>
                        )}
                        <span className="gender-option-label">پسر</span>
                    </button>
                </div>
            </div>
        </div>
    );
}
