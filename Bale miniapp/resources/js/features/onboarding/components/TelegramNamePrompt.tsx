export function TelegramNamePrompt({
    telegramName,
    busy,
    onAccept,
    onChangeRequested,
}: {
    telegramName: string;
    busy: boolean;
    onAccept: () => void;
    onChangeRequested: () => void;
}) {
    return (
        <div className="ai-ob-name-prompt">
            <div className="ai-ob-row ai-ob-row--assistant">
                <div className="ai-ob-bubble ai-ob-bubble--assistant">
                    نام تلگرام شما {telegramName} است. از همین نام در پروفایل استفاده کنیم؟
                </div>
            </div>

            <button type="button" className="ai-ob-cta ai-ob-cta--inline" disabled={busy} onClick={onAccept}>
                {busy ? <span className="ai-ob-cta__spinner" aria-hidden="true" /> : 'بله، استفاده کن'}
            </button>

            <button type="button" className="ai-ob-cta ai-ob-cta--secondary ai-ob-cta--inline" disabled={busy} onClick={onChangeRequested}>
                تغییر نام
            </button>
        </div>
    );
}
