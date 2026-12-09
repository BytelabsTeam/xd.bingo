import { useState } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import {
    BarChart3,
    Bot,
    Gamepad2,
    LayoutDashboard,
    MapPin,
    Menu,
    MessageSquare,
    ScanFace,
    Settings,
    Shield,
    Sparkles,
    Trophy,
    Users,
    EyeOff,
    X,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';

interface NavItem {
    to: string;
    labelKey: string;
    icon: typeof LayoutDashboard;
    end?: boolean;
}

interface NavSection {
    titleKey: string;
    items: NavItem[];
}

const sections: NavSection[] = [
    {
        titleKey: 'admin.sidebar.overview',
        items: [{ to: '/admin', labelKey: 'admin.sidebar.dashboard', icon: LayoutDashboard, end: true }],
    },
    {
        titleKey: 'admin.sidebar.members',
        items: [
            { to: '/admin/members', labelKey: 'admin.sidebar.memberSearch', icon: Users, end: true },
            { to: '/admin/members/review', labelKey: 'admin.sidebar.memberReview', icon: EyeOff },
            { to: '/admin/face-detection', labelKey: 'admin.sidebar.faceDetection', icon: ScanFace },
            { to: '/admin/members/analytics', labelKey: 'admin.sidebar.memberAnalytics', icon: BarChart3 },
            { to: '/admin/members/leaderboard', labelKey: 'admin.sidebar.memberLeaderboard', icon: Trophy },
            { to: '/admin/reports', labelKey: 'admin.sidebar.reports', icon: Shield },
        ],
    },
    {
        titleKey: 'admin.sidebar.economy',
        items: [
            { to: '/admin/plans', labelKey: 'admin.sidebar.plans', icon: Sparkles },
            { to: '/admin/economy/revenue', labelKey: 'admin.sidebar.revenue', icon: BarChart3 },
        ],
    },
    {
        titleKey: 'admin.sidebar.product',
        items: [
            { to: '/admin/features', labelKey: 'admin.sidebar.features', icon: Sparkles },
            { to: '/admin/games/flags', labelKey: 'admin.sidebar.gamesFlags', icon: Gamepad2 },
            { to: '/admin/admins', labelKey: 'admin.sidebar.admins', icon: Shield },
            { to: '/admin/settings', labelKey: 'admin.sidebar.settings', icon: Settings },
            { to: '/admin/ai-onboarding', labelKey: 'admin.sidebar.aiOnboarding', icon: Bot },
            {
                to: '/admin/tags',
                labelKey: 'admin.sidebar.tags',
                icon: Sparkles,
            },
            {
                to: '/admin/locations',
                labelKey: 'admin.sidebar.locations',
                icon: MapPin,
            },
            {
                to: '/admin/truth-or-dare/questions',
                labelKey: 'admin.sidebar.truthOrDareQuestions',
                icon: Gamepad2,
            },
            {
                to: '/admin/quiz-battle/questions',
                labelKey: 'admin.sidebar.quizBattleQuestions',
                icon: Gamepad2,
            },
            {
                to: '/admin/account-deletion/questions',
                labelKey: 'admin.sidebar.accountDeletionQuestions',
                icon: Users,
            },
            {
                to: '/admin/account-deletion/analytics',
                labelKey: 'admin.sidebar.accountDeletionAnalytics',
                icon: BarChart3,
            },
        ],
    },
    {
        titleKey: 'admin.sidebar.communications',
        items: [{ to: '/admin/broadcasts', labelKey: 'admin.sidebar.broadcasts', icon: MessageSquare }],
    },
];

function SidebarNav({ onNavigate }: { onNavigate?: () => void }) {
    const { t } = useTranslation();

    return (
        <nav className="flex-1 space-y-6 overflow-y-auto px-3 py-4">
            {sections.map((section) => (
                <div key={section.titleKey}>
                    <p className="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-zinc-500">
                        {t(section.titleKey)}
                    </p>
                    <ul className="space-y-0.5">
                        {section.items.map((item) => (
                            <li key={item.to}>
                                <NavLink
                                    to={item.to}
                                    end={item.end}
                                    onClick={onNavigate}
                                    className={({ isActive }) =>
                                        cn(
                                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors',
                                            isActive
                                                ? 'bg-white/10 text-white'
                                                : 'text-zinc-400 hover:bg-white/5 hover:text-zinc-200',
                                        )
                                    }
                                >
                                    <item.icon className="h-4 w-4 shrink-0" />
                                    {t(item.labelKey)}
                                </NavLink>
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </nav>
    );
}

export function AdminSidebar({ compactMobileBar = false }: { compactMobileBar?: boolean }) {
    const { t } = useTranslation();
    const location = useLocation();
    const [mobileOpen, setMobileOpen] = useState(false);

    const currentTitle = sections
        .flatMap((s) => s.items)
        .find((item) =>
            item.end ? location.pathname === item.to : location.pathname.startsWith(item.to),
        );

    return (
        <>
            {!compactMobileBar && (
                <div className="flex shrink-0 items-center gap-3 border-b border-zinc-800 bg-zinc-900 px-4 py-3 lg:hidden">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="text-zinc-300 hover:bg-white/10 hover:text-white"
                        onClick={() => setMobileOpen(true)}
                    >
                        <Menu className="h-5 w-5" />
                    </Button>
                    <span className="text-sm font-semibold text-white">
                        {currentTitle ? t(currentTitle.labelKey) : t('admin.title')}
                    </span>
                </div>
            )}

            {mobileOpen && (
                <div className="fixed inset-0 z-40 lg:hidden">
                    <button
                        type="button"
                        className="absolute inset-0 bg-black/50"
                        onClick={() => setMobileOpen(false)}
                        aria-label={t('common.cancel')}
                    />
                    <aside className="relative flex h-full w-72 max-w-[85vw] flex-col bg-zinc-900">
                        <div className="flex items-center justify-between border-b border-zinc-800 px-4 py-4">
                            <span className="font-bold text-white">{t('admin.title')}</span>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="text-zinc-300 hover:bg-white/10 hover:text-white"
                                onClick={() => setMobileOpen(false)}
                            >
                                <X className="h-5 w-5" />
                            </Button>
                        </div>
                        <SidebarNav onNavigate={() => setMobileOpen(false)} />
                    </aside>
                </div>
            )}

            <aside className="hidden w-64 shrink-0 flex-col bg-zinc-900 lg:flex">
                <div className="border-b border-zinc-800 px-5 py-5">
                    <p className="text-lg font-bold text-white">{t('admin.title')}</p>
                    <p className="mt-0.5 text-xs text-zinc-500">{t('admin.subtitle')}</p>
                </div>
                <SidebarNav />
            </aside>
        </>
    );
}
