import { useEffect, useState } from 'react';
import { beginLikeFlow, ensureLikeStatus } from '@/features/stranger/controllers/likesController';
import { openDirectMessageModal } from '@/features/stranger/controllers/directMessageController';
import { openEditProfile } from '@/features/stranger/controllers/editProfileController';
import { IconChat, IconEditProfile, IconThumbsUp } from '@/components/ui/AppIcon';
import { chatThreadPath } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';
import { isPartnerAccountDeleted } from '@/platform/errors/partnerDeleted';
import type { ExtendedProfile } from '../state/strangerStore';
import { useStrangerStore } from '../state/strangerStore';

interface ProfileActionsProps {
    profile: ExtendedProfile;
    isOwnProfile?: boolean;
    brutal?: boolean;
}

function ButtonSpinner() {
    return <span className="pv2-action-spinner" aria-hidden="true" />;
}

export function ProfileActions({
    profile,
    isOwnProfile = false,
    brutal = false,
}: ProfileActionsProps) {
    const showToast = useStrangerStore((s) => s.showToast);
    const likesEnabled = useStrangerStore((s) => s.likesEnabled);
    const likeBusy = useStrangerStore((s) => (profile.user_id ? s.likeBusyByUserId[profile.user_id] : false));
    const alreadyLiked = useStrangerStore((s) => (profile.user_id ? Boolean(s.likeStatusByUserId[profile.user_id]) : false));
    const [busy, setBusy] = useState<null | 'like' | 'open'>(null);
    const chatSession = profile.chat_session || null;
    const blockStatus = profile.block_status || {};
    const userId = profile.user_id;
    const deleted = isPartnerAccountDeleted(profile.account_status);

    useEffect(() => {
        if (deleted || !likesEnabled || !userId || isOwnProfile) {
            return;
        }
        if (typeof profile.liked === 'boolean') {
            useStrangerStore.getState().setLikeStatus(userId, profile.liked);
            return;
        }
        ensureLikeStatus(userId);
    }, [deleted, likesEnabled, userId, isOwnProfile, profile.liked]);

    if (deleted) {
        return null;
    }

    const onError = (err: unknown) => showToast(
        err instanceof Error ? err.message : 'خطایی رخ داد، دوباره تلاش کن.',
        'error',
    );

    const run = (key: NonNullable<typeof busy>, action: () => Promise<unknown>) => {
        if (busy) {
            return;
        }
        setBusy(key);
        action()
            .catch(onError)
            .finally(() => setBusy(null));
    };

    const openDirect = () =>
        openDirectMessageModal({
            userId: profile.user_id!,
            displayName: profile.display_name || 'کاربر',
            isVerified: Boolean(profile.is_verified),
        });

    const actionsClass = brutal ? 'pv-brutal__actions' : 'pv2-actions';
    const btn = (...mods: string[]) => {
        if (!brutal) {
            return ['pv2-action-btn', ...mods].join(' ');
        }
        const mapped = mods.map((m) => {
            if (m === 'pv2-action-btn--primary') return 'pv-brutal__btn--primary';
            if (m === 'pv2-action-btn--full') return 'pv-brutal__btn--full';
            if (m === 'pv2-action-btn--like') return 'pv-brutal__btn--like';
            if (m === 'pv2-action-btn--like-done') return 'is-liked';
            if (m === 'pv2-action-btn--direct') return 'pv-brutal__btn--direct';
            return m;
        });
        return ['pv-brutal__btn', ...mapped].join(' ');
    };

    if (isOwnProfile) {
        return (
            <div className={actionsClass}>
                <button
                    type="button"
                    className={btn('pv2-action-btn--primary', 'pv2-action-btn--full')}
                    onClick={() => openEditProfile().catch(onError)}
                >
                    <IconEditProfile width={18} height={18} aria-hidden="true" />
                    ویرایش پروفایل
                </button>
            </div>
        );
    }

    if (blockStatus.is_blocked_by_them) {
        return (
            <div className={brutal ? 'pv-brutal__blocked' : 'pv2-blocked-notice'}>
                شما توسط این کاربر مسدود شده‌اید
            </div>
        );
    }

    if (blockStatus.is_blocked_by_me) {
        return (
            <div className={brutal ? 'pv-brutal__blocked' : 'pv2-blocked-notice pv2-blocked-notice--self'}>
                این کاربر توسط شما مسدود شده است
            </div>
        );
    }

    if (chatSession?.session_id) {
        return (
            <div className={actionsClass}>
                {likesEnabled ? (
                    <button
                        type="button"
                        className={btn(
                            'pv2-action-btn--like',
                            alreadyLiked ? 'pv2-action-btn--like-done' : '',
                        )}
                        disabled={Boolean(likeBusy) || busy !== null || alreadyLiked}
                        onClick={() => {
                            if (!userId || alreadyLiked) {
                                return;
                            }
                            run('like', () => beginLikeFlow(userId));
                        }}
                    >
                        {likeBusy || busy === 'like'
                            ? <ButtonSpinner />
                            : <IconThumbsUp filled={alreadyLiked} width={18} height={18} aria-hidden="true" />}
                        {alreadyLiked ? 'لایک شده' : 'لایک'}
                    </button>
                ) : null}
                <button
                    type="button"
                    className={btn(
                        'pv2-action-btn--primary',
                        likesEnabled ? '' : 'pv2-action-btn--full',
                    )}
                    disabled={busy === 'open'}
                    onClick={() =>
                        run('open', async () => {
                            navigateTo(chatThreadPath(chatSession.session_id));
                        })
                    }
                >
                    {busy === 'open' ? <ButtonSpinner /> : <IconChat width={18} height={18} aria-hidden="true" />}
                    باز کردن گفتگو
                </button>
            </div>
        );
    }

    return (
        <div className={actionsClass}>
            {likesEnabled ? (
                <button
                    type="button"
                    className={btn(
                        'pv2-action-btn--like',
                        alreadyLiked ? 'pv2-action-btn--like-done' : '',
                    )}
                    disabled={Boolean(likeBusy) || busy !== null || alreadyLiked}
                    onClick={() => {
                        if (!userId || alreadyLiked) {
                            return;
                        }
                        run('like', () => beginLikeFlow(userId));
                    }}
                >
                    {likeBusy || busy === 'like'
                        ? <ButtonSpinner />
                        : <IconThumbsUp filled={alreadyLiked} width={18} height={18} aria-hidden="true" />}
                    {alreadyLiked ? 'لایک شده' : 'لایک'}
                </button>
            ) : null}
            <button
                type="button"
                className={btn(
                    'pv2-action-btn--direct',
                    likesEnabled ? '' : 'pv2-action-btn--full',
                )}
                onClick={openDirect}
            >
                <IconChat width={18} height={18} aria-hidden="true" />
                چت
            </button>
        </div>
    );
}
