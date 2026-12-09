import type { ReactNode } from 'react';

type ChatConfirmSheetProps = {
    title: string;
    subtitle: string;
    confirmLabel: string;
    cancelLabel?: string;
    icon: ReactNode;
    /** When true, icon + confirm use danger styling (delete). */
    danger?: boolean;
    children?: ReactNode;
    confirmDisabled?: boolean;
    onCancel: () => void;
    onConfirm: () => void;
};

export function ChatConfirmSheet({
    title,
    subtitle,
    confirmLabel,
    cancelLabel = 'انصراف',
    icon,
    danger = true,
    children,
    confirmDisabled = false,
    onCancel,
    onConfirm,
}: ChatConfirmSheetProps) {
    return (
        <div className="chat-delete-modal" onClick={onCancel}>
            <div className="chat-delete-modal__panel" onClick={(e) => e.stopPropagation()}>
                <div className="chat-delete-modal__handle" aria-hidden />
                <div
                    className={`chat-delete-modal__icon${danger ? '' : ' chat-delete-modal__icon--accent'}`}
                    aria-hidden
                >
                    {icon}
                </div>
                <p className="chat-delete-modal__title">{title}</p>
                <p className="chat-delete-modal__subtitle">{subtitle}</p>
                {children}
                <div className="chat-delete-modal__actions">
                    <button
                        type="button"
                        className={`chat-delete-modal__confirm${danger ? '' : ' chat-delete-modal__confirm--primary'}`}
                        disabled={confirmDisabled}
                        onClick={onConfirm}
                    >
                        {confirmLabel}
                    </button>
                    <button type="button" className="chat-delete-modal__cancel" onClick={onCancel}>
                        {cancelLabel}
                    </button>
                </div>
            </div>
        </div>
    );
}
