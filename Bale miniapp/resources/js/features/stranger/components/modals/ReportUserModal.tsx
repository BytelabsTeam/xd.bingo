import { useEffect, useState } from 'react';
import { IconChevronLeft, IconClose } from '@/components/ui/AppIcon';
import { closeReportModal, submitReport } from '@/features/stranger/controllers/profileController';
import {
    canSubmitReport,
    REPORT_NOTE_MAX_LENGTH,
    REPORT_REASONS,
    type ReportReasonId,
} from '@/features/stranger/data/reportReasons';
import { useStrangerStore } from '../../state/strangerStore';
import { ReportOfficerAvatar } from './ReportOfficerAvatar';

type ReportStep = 'reasons' | 'other';

export function ReportUserModal() {
    const open = useStrangerStore((s) => s.reportModalOpen);
    const target = useStrangerStore((s) => s.reportTarget);
    const note = useStrangerStore((s) => s.reportNote);
    const sending = useStrangerStore((s) => s.reportSending);
    const setReportReasonId = useStrangerStore((s) => s.setReportReasonId);
    const setReportNote = useStrangerStore((s) => s.setReportNote);
    const showToast = useStrangerStore((s) => s.showToast);
    const [step, setStep] = useState<ReportStep>('reasons');

    useEffect(() => {
        if (open) {
            setStep('reasons');
        }
    }, [open, target?.userId]);

    if (!open || !target) {
        return null;
    }

    const canSendOther = canSubmitReport('other', note) && !sending;

    const runSubmit = (reasonId: ReportReasonId) => {
        submitReport(reasonId).catch((err) => {
            showToast(err instanceof Error ? err.message : 'ارسال گزارش ناموفق بود.', 'error');
        });
    };

    const onPickReason = (reasonId: ReportReasonId) => {
        if (sending) {
            return;
        }
        if (reasonId === 'other') {
            setReportReasonId('other');
            setStep('other');
            return;
        }
        runSubmit(reasonId);
    };

    return (
        <div
            id="report-user-modal"
            className="modal-overlay open report-brutal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="report-user-title"
            dir="rtl"
            onClick={(e) => {
                if (e.target === e.currentTarget && !sending) {
                    closeReportModal();
                }
            }}
        >
            <div className={`report-brutal-card${step === 'other' ? ' report-brutal-card--other' : ''}`}>
                {step === 'reasons' ? (
                    <button
                        type="button"
                        className="report-brutal-close"
                        aria-label="بستن"
                        disabled={sending}
                        onClick={closeReportModal}
                    >
                        <IconClose width={18} height={18} />
                    </button>
                ) : (
                    <button
                        type="button"
                        className="report-brutal-back"
                        disabled={sending}
                        onClick={() => {
                            setStep('reasons');
                            setReportNote('');
                        }}
                    >
                        <IconChevronLeft width={18} height={18} />
                        <span>بازگشت</span>
                    </button>
                )}

                <header className="report-brutal-header">
                    <h2 id="report-user-title" className="report-brutal-title">
                        {step === 'reasons' ? 'گزارش' : 'سایر'}
                    </h2>
                    {step === 'reasons' ? (
                        <p className="report-brutal-subtitle">دلیل گزارش را انتخاب کنید</p>
                    ) : (
                        <p className="report-brutal-subtitle">مشکل را توضیح دهید تا بررسی کنیم</p>
                    )}
                </header>

                {/* Kept mounted across steps so the loop never restarts mid-cycle. */}
                <div className="report-brutal-hero">
                    <ReportOfficerAvatar sending={sending} />
                </div>

                {step === 'reasons' ? (
                    <div className="report-brutal-reasons" role="list">
                        {REPORT_REASONS.map((reason) => (
                            <button
                                key={reason.id}
                                type="button"
                                className="report-brutal-reason"
                                disabled={sending}
                                onClick={() => onPickReason(reason.id)}
                            >
                                {reason.label}
                            </button>
                        ))}
                    </div>
                ) : (
                    <div className="report-brutal-other">
                        <label htmlFor="report-user-note" className="visually-hidden">
                            توضیح مشکل
                        </label>
                        <textarea
                            id="report-user-note"
                            className="report-brutal-textarea"
                            placeholder="مشکل را توضیح دهید"
                            value={note}
                            maxLength={REPORT_NOTE_MAX_LENGTH}
                            rows={3}
                            disabled={sending}
                            onChange={(e) => setReportNote(e.target.value)}
                        />
                        <p className="report-brutal-hint">
                            مشخص کنید چه مشکلی در این پروفایل هست
                        </p>

                        <button
                            type="button"
                            className="report-brutal-btn report-brutal-btn--primary"
                            disabled={!canSendOther}
                            onClick={() => runSubmit('other')}
                        >
                            {sending ? (
                                <>
                                    <span className="spinner spinner--sm report-brutal-send-spinner" aria-hidden="true" />
                                    در حال ارسال…
                                </>
                            ) : (
                                'گزارش'
                            )}
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
}
