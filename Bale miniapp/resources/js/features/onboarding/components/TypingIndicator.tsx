export function TypingIndicator({ caption }: { caption?: string }) {
    return (
        <div className="ai-ob-row ai-ob-row--assistant">
            <div className="ai-ob-bubble ai-ob-bubble--assistant ai-ob-bubble--typing">
                <span className="ai-ob-typing-dots">
                    <span className="ai-ob-typing-dot" />
                    <span className="ai-ob-typing-dot" />
                    <span className="ai-ob-typing-dot" />
                </span>
                {caption && <span className="ai-ob-typing-caption">{caption}</span>}
            </div>
        </div>
    );
}
