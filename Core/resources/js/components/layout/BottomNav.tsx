import { Compass, Gamepad2, MessageCircle, Sparkles, ThumbsUp, User } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { NavLink } from 'react-router-dom';
import { cn } from '@/lib/utils';

const items = [
    { to: '/games', icon: Gamepad2, labelKey: 'nav.games' },
    { to: '/discover', icon: Compass, labelKey: 'nav.discover' },
    { to: '/plans', icon: Sparkles, labelKey: 'nav.plans' },
    { to: '/chat', icon: MessageCircle, labelKey: 'nav.match' },
    { to: '/likes', icon: ThumbsUp, labelKey: 'nav.likes' },
    { to: '/profile', icon: User, labelKey: 'nav.profile' },
] as const;

export function BottomNav() {
    const { t } = useTranslation();

    return (
        <nav className="sticky bottom-0 z-40 border-t border-border/80 bg-card/95 backdrop-blur-md safe-bottom">
            <div className="grid h-16 grid-cols-6">
                {items.map(({ to, icon: Icon, labelKey }) => (
                    <NavLink
                        key={to}
                        to={to}
                        className={({ isActive }) =>
                            cn(
                                'flex flex-col items-center justify-center gap-1 text-[9px] font-medium transition-colors sm:text-[10px]',
                                isActive ? 'text-brand' : 'text-muted-foreground hover:text-foreground',
                            )
                        }
                    >
                        <Icon className="h-5 w-5" strokeWidth={1.75} />
                        <span className="truncate px-0.5">{t(labelKey)}</span>
                    </NavLink>
                ))}
            </div>
        </nav>
    );
}
