import { useEffect, useRef, useState } from 'react';
import {
    dismissAppNotification,
    openFromNotification,
} from '@/features/chat/controllers/notificationToastController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { IconChat, IconClose, IconMatchHeart, IconThumbsUp } from '@/components/ui/AppIcon';

/** How long the toast stays fully visible before exit animation. */
const LIKE_NOTIFICATION_VISIBLE_MS = 4500;
const LIKE_NOTIFICATION_EXIT_MS = 280;

export function LikeNotificationToast() {
    const notification = useStrangerStore((s) => s.likeNotification);
    const [leaving, setLeaving] = useState(false);
    const exitTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        if (!notification) {
            setLeaving(false);
            return;
        }

        setLeaving(false);
        const autoHide = setTimeout(() => {
            setLeaving(true);
        }, LIKE_NOTIFICATION_VISIBLE_MS);

        return () => clearTimeout(autoHide);
    }, [notification?.id]);

    useEffect(() => {
        if (!leaving || !notification) {
            return;
        }
        exitTimerRef.current = setTimeout(() => {
            dismissAppNotification();
        }, LIKE_NOTIFICATION_EXIT_MS);
        return () => {
            if (exitTimerRef.current) {
                clearTimeout(exitTimerRef.current);
            }
        };
    }, [leaving, notification]);

    if (!notification) {
        return null;
    }

    const beginExit = () => {
        if (!leaving) {
            setLeaving(true);
        }
    };

    const kind = notification.kind;
    const Icon = kind === 'message'
        ? IconChat
        : kind === 'match'
            ? IconMatchHeart
            : IconThumbsUp;

    return (
        <div
            className={`like-notification like-notification--brutal${leaving ? ' like-notification--out' : ''} like-notification--${kind}`}
            role="status"
            aria-live="polite"
        >
            <div className="like-notification__card">
                <button
                    type="button"
                    className="like-notification__main"
                    onClick={() => openFromNotification()}
                >
                    <span className="like-notification__icon" aria-hidden="true">
                        <Icon filled width={20} height={20} />
                    </span>
                    <span className="like-notification__text">
                        <strong className="like-notification__title">{notification.title}</strong>
                        <span className="like-notification__body">{notification.body}</span>
                    </span>
                </button>
                <button
                    type="button"
                    className="like-notification__close"
                    aria-label="بستن"
                    onClick={beginExit}
                >
                    <IconClose width={14} height={14} aria-hidden="true" />
                </button>
            </div>
        </div>
    );
}
