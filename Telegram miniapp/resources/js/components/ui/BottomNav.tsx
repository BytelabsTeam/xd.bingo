import {
    IconHome,
    IconMatchHeart,
    IconPaperPlane,
    IconSparkles,
} from '@/components/ui/AppIcon';
import { ChatUnreadBadge } from '@/features/chat/components/ChatUnreadBadge';
import { LikesReceivedBadge } from '@/features/chat/components/LikesInboxHub';
import { getDefaultAvatarUrl } from '@/features/stranger/helpers';
import { switchBottomTab } from '@/features/stranger/controllers/navigationController';
import { saveDiscoveryScrollIfActive } from '@/features/stranger/helpers/gridDiscoveryScroll';
import type { BottomTab } from '@/features/stranger/state/strangerStore';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { pathForTab } from '@/platform/api/pageRoutes';
import { routes } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';
import type { ReactNode, SVGProps } from 'react';

type TabIcon = (props: SVGProps<SVGSVGElement> & { filled?: boolean }) => ReactNode;

/** LTR visual order: Match | Messages | Home | Likes | Profile */
const tabs: { id: BottomTab; label: string; Icon?: TabIcon; avatar?: boolean }[] = [
    { id: 'tag-pair-match', label: 'مچ', Icon: IconSparkles },
    { id: 'chat', label: 'چت', Icon: IconPaperPlane },
    { id: 'discover', label: 'خانه', Icon: IconHome },
    { id: 'likes', label: 'لایک‌ها', Icon: IconMatchHeart },
    { id: 'profile', label: 'پروفایل', avatar: true },
];

interface BottomNavProps {
    hidden?: boolean;
}

export function BottomNav({ hidden }: BottomNavProps) {
    const activeBottomTab = useStrangerStore((s) => s.activeBottomTab);
    const cachedProfile = useStrangerStore((s) => s.cachedProfile);
    const avatarSrc = cachedProfile?.avatar_url || getDefaultAvatarUrl(cachedProfile?.gender);

    return (
        <nav className="bottom-nav bottom-nav--brutal" hidden={hidden} aria-label="منوی اصلی">
            <div className="bottom-nav__cluster">
                <div className="bottom-nav__pill">
                    {tabs.map(({ id, label, Icon, avatar }) => {
                        const active = activeBottomTab === id;
                        return (
                            <button
                                key={id}
                                type="button"
                                className={`bottom-nav__item${active ? ' bottom-nav__item--active' : ''}`}
                                aria-label={label}
                                aria-current={active ? 'page' : undefined}
                                onClick={() => {
                                    if (id === 'chat') {
                                        saveDiscoveryScrollIfActive();
                                        navigateTo(routes.chatInbox);
                                        return;
                                    }
                                    switchBottomTab(id);
                                    navigateTo(pathForTab(id), { replace: true });
                                }}
                            >
                                <span className="bottom-nav__icon-wrap">
                                    {avatar ? (
                                        <img
                                            className="bottom-nav__avatar"
                                            src={avatarSrc}
                                            alt=""
                                            draggable={false}
                                        />
                                    ) : Icon ? (
                                        <Icon filled={active} className="bottom-nav__icon" />
                                    ) : null}
                                    {id === 'chat' ? <ChatUnreadBadge size="sm" /> : null}
                                    {id === 'likes' ? <LikesReceivedBadge /> : null}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>
        </nav>
    );
}
