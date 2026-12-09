import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

const POPUP_TITLE = 'تازه بهمون اضافه شده و هنوز با کسی چت نکرده';
const POPUP_BODY = 'بهش پیام بده و شانس خودتو امتحان کن';
const CLOSE_MS = 220;

export interface FirstChatBadgeContext {
    isOwnProfile?: boolean;
    isActiveChatPartner?: boolean;
}

export function shouldShowFirstChatBadge(
    profile: { has_chat?: boolean },
    context: FirstChatBadgeContext = {},
): boolean {
    if (profile.has_chat !== false) {
        return false;
    }
    if (context.isOwnProfile) {
        return false;
    }
    if (context.isActiveChatPartner) {
        return false;
    }
    return true;
}

interface PopupStyle {
    top: number;
    left: number;
    transformOrigin: string;
    placement: 'above' | 'below';
}

function placePopup(anchor: DOMRect): PopupStyle {
    const gap = 12;
    const estimatedH = 140;
    const estimatedW = Math.min(300, window.innerWidth - 24);
    const spaceAbove = anchor.top;
    const placement: 'above' | 'below' =
        spaceAbove >= estimatedH + gap + 8 ? 'above' : 'below';

    let top = placement === 'above'
        ? anchor.top - gap
        : anchor.bottom + gap;
    let left = anchor.left + anchor.width / 2;

    const half = estimatedW / 2;
    const pad = 12;
    left = Math.min(Math.max(left, pad + half), window.innerWidth - pad - half);

    if (placement === 'above') {
        return {
            top,
            left,
            transformOrigin: 'bottom center',
            placement,
        };
    }
    return {
        top,
        left,
        transformOrigin: 'top center',
        placement,
    };
}

interface FirstChatBadgeProps {
    className?: string;
}

/** Icon-only badge for members who have never had a real chat. Tap opens a brutal callout. */
export function FirstChatBadge({
    className = 'first-chat-badge',
}: FirstChatBadgeProps) {
    const buttonRef = useRef<HTMLButtonElement>(null);
    const popupRef = useRef<HTMLDivElement>(null);
    const [mounted, setMounted] = useState(false);
    const [open, setOpen] = useState(false);
    const [popupStyle, setPopupStyle] = useState<PopupStyle | null>(null);
    const closeTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const titleId = useId();

    const clearCloseTimer = useCallback(() => {
        if (closeTimerRef.current) {
            clearTimeout(closeTimerRef.current);
            closeTimerRef.current = null;
        }
    }, []);

    useEffect(() => () => clearCloseTimer(), [clearCloseTimer]);

    const updatePosition = useCallback(() => {
        const el = buttonRef.current;
        if (!el) return;
        setPopupStyle(placePopup(el.getBoundingClientRect()));
    }, []);

    useLayoutEffect(() => {
        if (!mounted) return;
        updatePosition();
    }, [mounted, updatePosition]);

    useEffect(() => {
        if (!mounted) return;

        const onReposition = () => updatePosition();
        window.addEventListener('resize', onReposition);
        window.addEventListener('scroll', onReposition, true);
        return () => {
            window.removeEventListener('resize', onReposition);
            window.removeEventListener('scroll', onReposition, true);
        };
    }, [mounted, updatePosition]);

    const requestClose = useCallback(() => {
        setOpen(false);
        clearCloseTimer();
        closeTimerRef.current = setTimeout(() => {
            setMounted(false);
            setPopupStyle(null);
            closeTimerRef.current = null;
        }, CLOSE_MS);
    }, [clearCloseTimer]);

    const requestOpen = useCallback(() => {
        clearCloseTimer();
        setMounted(true);
        // next frame so enter transition runs
        requestAnimationFrame(() => {
            requestAnimationFrame(() => setOpen(true));
        });
    }, [clearCloseTimer]);

    useEffect(() => {
        if (!mounted) return;

        const onPointerDown = (event: PointerEvent) => {
            const target = event.target as Node | null;
            if (!target) return;
            if (buttonRef.current?.contains(target)) return;
            if (popupRef.current?.contains(target)) return;
            requestClose();
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                requestClose();
            }
        };

        document.addEventListener('pointerdown', onPointerDown, true);
        document.addEventListener('keydown', onKeyDown);
        return () => {
            document.removeEventListener('pointerdown', onPointerDown, true);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [mounted, requestClose]);

    const onActivate = (event: React.SyntheticEvent) => {
        event.preventDefault();
        event.stopPropagation();
        if (mounted && open) {
            requestClose();
        } else {
            requestOpen();
        }
    };

    const popup = mounted && popupStyle
        ? createPortal(
            <div
                ref={popupRef}
                className={`first-chat-popup first-chat-popup--${popupStyle.placement}${open ? ' first-chat-popup--open' : ''}`}
                role="dialog"
                aria-labelledby={titleId}
                style={{
                    top: popupStyle.top,
                    left: popupStyle.left,
                    transformOrigin: popupStyle.transformOrigin,
                }}
                onClick={(event) => event.stopPropagation()}
                onPointerDown={(event) => event.stopPropagation()}
            >
                <span className="first-chat-popup__chip" aria-hidden="true">
                    <span className="first-chat-popup__chip-icon">🍀</span>
                    شانس اول
                </span>
                <strong id={titleId} className="first-chat-popup__title">{POPUP_TITLE}</strong>
                <span className="first-chat-popup__body">{POPUP_BODY}</span>
                <span className="first-chat-popup__pointer" aria-hidden="true" />
            </div>,
            document.body,
        )
        : null;

    return (
        <>
            <button
                ref={buttonRef}
                type="button"
                className={`${className}${open ? ' first-chat-badge--open' : ''}`}
                aria-label={`${POPUP_TITLE} — ${POPUP_BODY}`}
                aria-expanded={open}
                aria-haspopup="dialog"
                onClick={onActivate}
                onPointerDown={(event) => event.stopPropagation()}
            >
                <span className="first-chat-badge__icon" aria-hidden="true">🍀</span>
            </button>
            {popup}
        </>
    );
}
