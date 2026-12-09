import { useCallback, useEffect, useRef, useState } from 'react';
import { apiGet, apiPost } from '@/platform/api/client';
import { DEV_BOT_PREVIEW, DEV_CHAT } from '@/platform/api/endpoints';
import { getDevTelegramUserId } from '@/platform/telegram/mockTelegramWebApp';
import { getDefaultAvatarUrl } from '@/features/stranger/helpers';

interface ChatMessage {
    id: string;
    text: string;
    from: 'user' | 'bot' | 'partner' | 'system';
    inlineKeyboard?: Array<Array<{ text: string; callback_data: string }>>;
}

interface CoreChatMessage {
    id: number;
    body?: string | null;
    sender_id?: number;
    content_type?: string;
    system_event?: string | null;
    created_at?: string;
}

interface ChatPartner {
    id?: number;
    display_name?: string | null;
    anonymous_alias?: string | null;
    visibility?: string;
}

interface PartnerProfile {
    display_name?: string;
    avatar_url?: string;
    gender_label?: string;
    age?: number;
    province?: { name_fa?: string };
    city?: { name_fa?: string };
}

interface ActiveChatResponse {
    external_user_id?: string;
    has_active_chat?: boolean;
    session?: { id?: number; session_id?: number; product_line?: string; status?: string } | null;
    partner?: ChatPartner | null;
    partner_profile?: PartnerProfile | null;
    messages?: CoreChatMessage[];
    viewer_id?: number | null;
}

interface BotPreviewResponse {
    external_user_id?: string;
    state?: string;
    messages?: Array<{
        type?: string;
        text?: string;
        params?: {
            reply_markup?: {
                keyboard?: Array<Array<{ text: string }>>;
                inline_keyboard?: Array<Array<{ text: string; callback_data: string }>>;
                remove_keyboard?: boolean;
            };
        };
    }>;
}

type ViewMode = 'loading' | 'no-chat' | 'active-chat';

function extractReplyKeyboard(messages: BotPreviewResponse['messages']): string[][] {
    if (!messages?.length) {
        return [];
    }

    for (let i = messages.length - 1; i >= 0; i -= 1) {
        const markup = messages[i]?.params?.reply_markup;
        if (markup?.remove_keyboard) {
            return [];
        }
        if (markup?.keyboard?.length) {
            return markup.keyboard.map((row) => row.map((btn) => btn.text));
        }
    }

    return [];
}

function mapBotMessages(messages: BotPreviewResponse['messages']): ChatMessage[] {
    if (!messages?.length) {
        return [];
    }

    return messages
        .filter((m) => m.text)
        .map((m, index) => ({
            id: `bot-${index}-${m.text}`,
            text: m.text || '',
            from: 'bot' as const,
            inlineKeyboard: m.params?.reply_markup?.inline_keyboard,
        }));
}

function mapCoreMessages(messages: CoreChatMessage[], viewerId: number | null): ChatMessage[] {
    return messages.map((message) => {
        const isSystem = message.content_type === 'System' || message.system_event;
        const isMine = viewerId !== null && message.sender_id === viewerId;

        return {
            id: `core-${message.id}`,
            text: message.body || (isSystem ? `[${message.system_event || 'system'}]` : ''),
            from: isSystem ? 'system' : isMine ? 'user' : 'partner',
        };
    });
}

function resolveSessionId(session?: ActiveChatResponse['session']): number | null {
    if (!session) {
        return null;
    }

    const id = session.id ?? session.session_id;
    return id != null && id > 0 ? id : null;
}

function partnerDisplayName(partner: ChatPartner | null | undefined, profile: PartnerProfile | null | undefined): string {
    if (profile?.display_name) {
        return profile.display_name;
    }
    if (partner?.display_name) {
        return partner.display_name;
    }
    if (partner?.anonymous_alias) {
        return partner.anonymous_alias;
    }
    return 'ناشناس';
}

export function DevChatSimulatorPage() {
    const [externalUserId, setExternalUserId] = useState(() => getDevTelegramUserId());
    const [viewMode, setViewMode] = useState<ViewMode>('loading');
    const [sessionId, setSessionId] = useState<number | null>(null);
    const [viewerId, setViewerId] = useState<number | null>(null);
    const [partner, setPartner] = useState<ChatPartner | null>(null);
    const [partnerProfile, setPartnerProfile] = useState<PartnerProfile | null>(null);
    const [chatMessages, setChatMessages] = useState<ChatMessage[]>([]);
    const [draft, setDraft] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [showBotPreview, setShowBotPreview] = useState(false);
    const [botState, setBotState] = useState('');
    const [botMessages, setBotMessages] = useState<ChatMessage[]>([]);
    const [replyKeyboard, setReplyKeyboard] = useState<string[][]>([]);
    const lastMessageIdRef = useRef(0);
    const bootstrappedRef = useRef(false);

    const query = useCallback((afterId?: number) => (
        afterId ? `?after_id=${afterId}` : ''
    ), []);

    const applyActiveChat = useCallback((data: ActiveChatResponse) => {
        if (data.external_user_id) {
            setExternalUserId(data.external_user_id);
        }

        if (!data.has_active_chat || resolveSessionId(data.session) === null) {
            setViewMode('no-chat');
            setSessionId(null);
            setPartner(null);
            setPartnerProfile(null);
            setChatMessages([]);
            setViewerId(null);
            lastMessageIdRef.current = 0;
            return;
        }

        const mapped = mapCoreMessages(data.messages || [], data.viewer_id ?? null);
        const lastId = (data.messages || []).reduce((max, item) => Math.max(max, item.id || 0), 0);

        setViewMode('active-chat');
        setSessionId(resolveSessionId(data.session));
        setPartner(data.partner ?? null);
        setPartnerProfile(data.partner_profile ?? null);
        setViewerId(data.viewer_id ?? null);
        setChatMessages(mapped);
        lastMessageIdRef.current = lastId;
        setError('');
    }, []);

    const loadActiveChat = useCallback(async (afterId?: number) => {
        const data = await apiGet<ActiveChatResponse>(query(afterId), DEV_CHAT);

        if (afterId) {
            if (!data.has_active_chat) {
                applyActiveChat(data);
                return;
            }

            const incoming = mapCoreMessages(data.messages || [], data.viewer_id ?? viewerId);
            if (incoming.length === 0) {
                return;
            }

            setChatMessages((prev) => [...prev, ...incoming]);
            const lastId = (data.messages || []).reduce((max, item) => Math.max(max, item.id || 0), afterId);
            lastMessageIdRef.current = Math.max(lastMessageIdRef.current, lastId);
            return;
        }

        applyActiveChat(data);
    }, [applyActiveChat, query, viewerId]);

    const sendChatMessage = useCallback(async (text: string) => {
        if (!text.trim() || sessionId === null) {
            return;
        }

        setLoading(true);
        setDraft('');
        try {
            const sent = await apiPost<CoreChatMessage>(
                '',
                { session_id: sessionId, body: text },
                `${DEV_CHAT}/messages`,
            );

            const mapped = mapCoreMessages([sent], viewerId);
            setChatMessages((prev) => [...prev, ...mapped]);
            if (sent.id) {
                lastMessageIdRef.current = Math.max(lastMessageIdRef.current, sent.id);
            }
        } catch (err) {
            setError(err instanceof Error ? err.message : 'ارسال پیام ناموفق بود.');
        } finally {
            setLoading(false);
        }
    }, [sessionId, viewerId]);

    const endChat = useCallback(async () => {
        if (sessionId === null) {
            return;
        }

        setLoading(true);
        try {
            await apiPost(
                '',
                { session_id: sessionId },
                `${DEV_CHAT}/end`,
            );
            applyActiveChat({ has_active_chat: false });
        } catch (err) {
            setError(err instanceof Error ? err.message : 'پایان گفتگو ناموفق بود.');
        } finally {
            setLoading(false);
        }
    }, [applyActiveChat, sessionId]);

    const appendBotMessages = useCallback((userText: string | null, response: BotPreviewResponse) => {
        setBotState(response.state || '');
        setBotMessages((prev) => {
            const next = [...prev];
            if (userText) {
                next.push({ id: `user-${Date.now()}`, text: userText, from: 'user' });
            }
            next.push(...mapBotMessages(response.messages));
            return next;
        });
        setReplyKeyboard(extractReplyKeyboard(response.messages));
    }, []);

    const sendBotPayload = useCallback(async (payload: Record<string, unknown>, userText: string | null) => {
        setLoading(true);
        try {
            const data = await apiPost<BotPreviewResponse>(
                '',
                payload,
                DEV_BOT_PREVIEW,
            );
            appendBotMessages(userText, data);
        } finally {
            setLoading(false);
        }
    }, [appendBotMessages]);

    const sendBotText = useCallback(async (text: string) => {
        if (!text.trim()) {
            return;
        }
        await sendBotPayload({ text }, text);
    }, [sendBotPayload]);

    useEffect(() => {
        if (bootstrappedRef.current) {
            return;
        }
        bootstrappedRef.current = true;

        loadActiveChat().catch((err) => {
            setViewMode('no-chat');
            setError(err instanceof Error ? err.message : 'بارگذاری گفتگو ناموفق بود.');
        });
    }, [loadActiveChat]);

    useEffect(() => {
        if (viewMode !== 'active-chat' || sessionId === null) {
            return undefined;
        }

        const timer = window.setInterval(() => {
            loadActiveChat(lastMessageIdRef.current).catch(() => {});
        }, 4000);

        return () => window.clearInterval(timer);
    }, [loadActiveChat, sessionId, viewMode]);

    const partnerName = partnerDisplayName(partner, partnerProfile);
    const partnerAvatar = partnerProfile?.avatar_url || getDefaultAvatarUrl();

    return (
        <div className="dcs-root">
            <header className="dcs-header">
                <span>Dev Chat Simulator</span>
                {viewMode === 'active-chat' && (
                    <button type="button" className="dcs-header-btn" disabled={loading} onClick={() => endChat().catch(() => {})}>
                        پایان چت
                    </button>
                )}
            </header>

            <div className="dcs-meta">
                user: {externalUserId}
                {viewMode === 'active-chat' && sessionId ? ` · session: ${sessionId}` : ''}
                {showBotPreview && botState ? ` · bot: ${botState}` : ''}
            </div>

            {viewMode === 'loading' && (
                <div className="dcs-empty">در حال بررسی گفتگوی فعال...</div>
            )}

            {viewMode === 'no-chat' && (
                <div className="dcs-empty">
                    <p className="dcs-empty-title">گفتگوی فعالی ندارید</p>
                    <p className="dcs-empty-hint">برای شروع چت از بات تلگرام یا مینی‌اپ استفاده کنید.</p>
                    {error && <p className="dcs-error">{error}</p>}
                </div>
            )}

            {viewMode === 'active-chat' && (
                <>
                    <div className="dcs-partner">
                        <img className="dcs-partner-avatar" src={partnerAvatar} alt={partnerName} />
                        <div className="dcs-partner-info">
                            <div className="dcs-partner-name">{partnerName}</div>
                            <div className="dcs-partner-meta">
                                {partner?.visibility === 'Anonymous' && (
                                    <span className="dcs-partner-badge">ناشناس</span>
                                )}
                                {partnerProfile?.gender_label && (
                                    <span>{partnerProfile.gender_label}</span>
                                )}
                                {partnerProfile?.age != null && (
                                    <span>{partnerProfile.age} ساله</span>
                                )}
                                {partnerProfile?.province?.name_fa && partnerProfile?.city?.name_fa && (
                                    <span>{partnerProfile.province.name_fa} · {partnerProfile.city.name_fa}</span>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="dcs-messages">
                        {chatMessages.length === 0 && (
                            <div className="dcs-empty-inline">هنوز پیامی نیست. اولین پیام را بفرستید.</div>
                        )}
                        {chatMessages.map((message) => (
                            <div key={message.id} className={`dcs-message dcs-message--${message.from}`}>
                                {message.text}
                            </div>
                        ))}
                    </div>

                    {error && <div className="dcs-error-bar">{error}</div>}

                    <div className="dcs-composer">
                        <input
                            className="dcs-input"
                            value={draft}
                            onChange={(e) => setDraft(e.target.value)}
                            placeholder="پیام..."
                            disabled={loading}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    sendChatMessage(draft).catch(() => {});
                                }
                            }}
                        />
                        <button
                            type="button"
                            className="dcs-send"
                            disabled={loading}
                            onClick={() => sendChatMessage(draft).catch(() => {})}
                        >
                            ارسال
                        </button>
                    </div>
                </>
            )}

            <div className="dcs-bot-toggle-wrap">
                <button
                    type="button"
                    className="dcs-bot-toggle"
                    onClick={() => {
                        setShowBotPreview((open) => !open);
                    }}
                >
                    {showBotPreview ? 'بستن شبیه‌ساز بات' : 'شبیه‌ساز منوی بات'}
                </button>
            </div>

            {showBotPreview && (
                <div className="dcs-bot-panel">
                    <div className="dcs-messages dcs-messages--bot">
                        {botMessages.map((message) => (
                            <div key={message.id} className={`dcs-message dcs-message--${message.from}`}>
                                {message.text}
                                {message.inlineKeyboard?.length ? (
                                    <div className="dcs-inline-row">
                                        {message.inlineKeyboard.flat().map((btn) => (
                                            <button
                                                key={btn.callback_data}
                                                type="button"
                                                className="dcs-inline-btn"
                                                onClick={() => sendBotPayload(
                                                    { callback_data: btn.callback_data },
                                                    btn.text,
                                                ).catch(() => {})}
                                                disabled={loading}
                                            >
                                                {btn.text}
                                            </button>
                                        ))}
                                    </div>
                                ) : null}
                            </div>
                        ))}
                    </div>

                    {replyKeyboard.length > 0 && (
                        <div className="dcs-keyboard">
                            {replyKeyboard.map((row, rowIndex) => (
                                <div key={`row-${rowIndex}`} className="dcs-keyboard-row">
                                    {row.map((label) => (
                                        <button
                                            key={label}
                                            type="button"
                                            className="dcs-keyboard-btn"
                                            disabled={loading}
                                            onClick={() => sendBotText(label).catch(() => {})}
                                        >
                                            {label}
                                        </button>
                                    ))}
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="dcs-composer">
                        <input
                            className="dcs-input"
                            placeholder="دستور یا پیام بات..."
                            disabled={loading}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    const input = e.currentTarget;
                                    sendBotText(input.value).then(() => {
                                        input.value = '';
                                    }).catch(() => {});
                                }
                            }}
                        />
                        <button
                            type="button"
                            className="dcs-send"
                            disabled={loading}
                            onClick={(e) => {
                                const input = e.currentTarget.previousElementSibling as HTMLInputElement | null;
                                if (!input) {
                                    return;
                                }
                                sendBotText(input.value).then(() => {
                                    input.value = '';
                                }).catch(() => {});
                            }}
                        >
                            بات
                        </button>
                        <button
                            type="button"
                            className="dcs-send dcs-send--ghost"
                            disabled={loading}
                            onClick={() => sendBotText('/start').catch(() => {})}
                        >
                            /start
                        </button>
                    </div>
                </div>
            )}

        </div>
    );
}
