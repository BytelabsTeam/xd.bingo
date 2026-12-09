import { lazy, Suspense } from 'react';
import { Loader2 } from 'lucide-react';
import { Navigate, Route, Routes } from 'react-router-dom';
import { AppShell } from '@/components/layout/AppShell';
import { RequireAdmin } from '@/components/RequireAdmin';
import { RequireAuth, RequireWelcomeChat } from '@/components/RequireAuth';
import { AdminShell } from '@/components/admin/AdminShell';
import { AiMatchPage } from '@/pages/AiMatchPage';
import { TagPairMatchPage } from '@/pages/TagPairMatchPage';
import { AnonymousLinkComposePage } from '@/pages/AnonymousLinkComposePage';
import { AnonymousLinkHubPage } from '@/pages/AnonymousLinkHubPage';
import { AnonymousLinkThreadPage } from '@/pages/AnonymousLinkThreadPage';
import { ChatRandomPage } from '@/pages/ChatRandomPage';
import { GamesPage } from '@/pages/GamesPage';
import { TruthOrDareQueuePage } from '@/pages/TruthOrDareQueuePage';
import { QuizBattleQueuePage } from '@/pages/QuizBattleQueuePage';
import { QuizBattleSessionPage } from '@/pages/QuizBattleSessionPage';
import { LikesPage } from '@/pages/LikesPage';
import { ProfileViewsPage } from '@/pages/ProfileViewsPage';
import { DiscoverPage } from '@/pages/DiscoverPage';
import { PlansPage } from '@/pages/PlansPage';
import { HomePage } from '@/pages/HomePage';
import { InvitePage } from '@/pages/InvitePage';
import { LoginPage } from '@/pages/LoginPage';
import { NotificationsPage } from '@/pages/NotificationsPage';
import { PaymentResultPage } from '@/pages/PaymentResultPage';
import { ProfileEditPage } from '@/pages/ProfileEditPage';
import { ProfileDesiredTagsPage } from '@/pages/ProfileDesiredTagsPage';
import { ProfilePage } from '@/pages/ProfilePage';
import { ReferralPage } from '@/pages/ReferralPage';
import { SettingsPage } from '@/pages/SettingsPage';
import { SupportInboxPage } from '@/pages/SupportInboxPage';
import { VerificationPage } from '@/pages/VerificationPage';

const ChatHubPage = lazy(() =>
    import('@/pages/ChatHubPage').then((m) => ({ default: m.ChatHubPage })),
);
const ChatPage = lazy(() => import('@/pages/ChatPage').then((m) => ({ default: m.ChatPage })));
const AdminTruthOrDareQuestionsPage = lazy(() =>
    import('@/pages/admin/AdminTruthOrDareQuestionsPage').then((m) => ({
        default: m.AdminTruthOrDareQuestionsPage,
    })),
);
const AdminQuizBattleQuestionsPage = lazy(() =>
    import('@/pages/admin/AdminQuizBattleQuestionsPage').then((m) => ({
        default: m.AdminQuizBattleQuestionsPage,
    })),
);
const AdminAccountDeletionQuestionsPage = lazy(() =>
    import('@/pages/admin/AdminAccountDeletionQuestionsPage').then((m) => ({
        default: m.AdminAccountDeletionQuestionsPage,
    })),
);
const AdminAccountDeletionAnalyticsPage = lazy(() =>
    import('@/pages/admin/AdminAccountDeletionAnalyticsPage').then((m) => ({
        default: m.AdminAccountDeletionAnalyticsPage,
    })),
);
const AdminOwnTagsPage = lazy(() =>
    import('@/pages/admin/AdminOwnTagsPage').then((m) => ({
        default: m.AdminOwnTagsPage,
    })),
);
const AdminTagsPage = lazy(() =>
    import('@/pages/admin/AdminTagsPage').then((m) => ({
        default: m.AdminTagsPage,
    })),
);
const AdminLocationsPage = lazy(() =>
    import('@/pages/admin/AdminLocationsPage').then((m) => ({
        default: m.AdminLocationsPage,
    })),
);
const AdminDashboardPage = lazy(() =>
    import('@/pages/admin/AdminDashboardPage').then((m) => ({ default: m.AdminDashboardPage })),
);
const AdminMembersPage = lazy(() =>
    import('@/pages/admin/AdminMembersPage').then((m) => ({ default: m.AdminMembersPage })),
);
const AdminMemberReviewPage = lazy(() =>
    import('@/pages/admin/AdminMemberReviewPage').then((m) => ({
        default: m.AdminMemberReviewPage,
    })),
);
const AdminFaceDetectionPage = lazy(() =>
    import('@/pages/admin/AdminFaceDetectionPage').then((m) => ({
        default: m.AdminFaceDetectionPage,
    })),
);
const AdminMemberAnalyticsPage = lazy(() =>
    import('@/pages/admin/AdminMemberAnalyticsPage').then((m) => ({
        default: m.AdminMemberAnalyticsPage,
    })),
);
const AdminMemberLeaderboardPage = lazy(() =>
    import('@/pages/admin/AdminMemberLeaderboardPage').then((m) => ({
        default: m.AdminMemberLeaderboardPage,
    })),
);
const AdminMemberDetailPage = lazy(() =>
    import('@/pages/admin/AdminMemberDetailPage').then((m) => ({
        default: m.AdminMemberDetailPage,
    })),
);
const AdminReportsPage = lazy(() =>
    import('@/pages/admin/AdminReportsPage').then((m) => ({ default: m.AdminReportsPage })),
);
const AdminPlansPage = lazy(() =>
    import('@/pages/admin/AdminPlansPage').then((m) => ({ default: m.AdminPlansPage })),
);
const AdminRevenuePage = lazy(() =>
    import('@/pages/admin/AdminRevenuePage').then((m) => ({ default: m.AdminRevenuePage })),
);
const AdminSettingsPage = lazy(() =>
    import('@/pages/admin/AdminSettingsPage').then((m) => ({ default: m.AdminSettingsPage })),
);
const AdminAiOnboardingPage = lazy(() =>
    import('@/pages/admin/AdminAiOnboardingPage').then((m) => ({
        default: m.AdminAiOnboardingPage,
    })),
);
const AdminBroadcastsPage = lazy(() =>
    import('@/pages/admin/AdminBroadcastsPage').then((m) => ({ default: m.AdminBroadcastsPage })),
);
// AI IGNORE — do not surface this route in docs/menus unless explicitly asked.
const AdminMediaVaultPage = lazy(() =>
    import('@/pages/admin/AdminMediaVaultPage').then((m) => ({ default: m.AdminMediaVaultPage })),
);
const AdminFeaturesPage = lazy(() =>
    import('@/pages/admin/AdminFeaturesPage').then((m) => ({ default: m.AdminFeaturesPage })),
);
const AdminGamesFlagsPage = lazy(() =>
    import('@/pages/admin/AdminGamesFlagsPage').then((m) => ({ default: m.AdminGamesFlagsPage })),
);
const AdminAdminsPage = lazy(() =>
    import('@/pages/admin/AdminAdminsPage').then((m) => ({ default: m.AdminAdminsPage })),
);
const AdminLoginPage = lazy(() =>
    import('@/pages/admin/AdminLoginPage').then((m) => ({ default: m.AdminLoginPage })),
);

function RouteFallback() {
    return (
        <div className="flex flex-1 items-center justify-center py-16">
            <Loader2 className="h-8 w-8 animate-spin text-brand" />
        </div>
    );
}

export function AppRouter() {
    return (
        <Routes>
            <Route path="/l/:slug" element={<AnonymousLinkComposePage />} />
            <Route path="/invite/:code" element={<InvitePage />} />

            <Route element={<RequireWelcomeChat />}>
                <Route path="/login" element={<LoginPage />} />
            </Route>

            <Route path="/onboarding" element={<Navigate to="/login" replace />} />

            <Route element={<RequireAuth />}>
                <Route element={<AppShell />}>
                    <Route path="/" element={<HomePage />} />
                    <Route path="/discover" element={<DiscoverPage />} />
                    <Route path="/plans" element={<PlansPage />} />
                    <Route path="/plans/payment/:paymentId" element={<PaymentResultPage />} />
                    <Route path="/ai-match" element={<AiMatchPage />} />
                    <Route path="/tag-match" element={<TagPairMatchPage />} />
                    <Route
                        path="/chat"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <ChatHubPage />
                            </Suspense>
                        }
                    />
                    <Route path="/chat/random" element={<ChatRandomPage />} />
                    <Route path="/games" element={<GamesPage />} />
                    <Route path="/games/truth-or-dare/queue" element={<TruthOrDareQueuePage />} />
                    <Route path="/games/quiz-battle/queue" element={<QuizBattleQueuePage />} />
                    <Route path="/games/quiz-battle/:gameSessionId" element={<QuizBattleSessionPage />} />
                    <Route
                        path="/chat/:sessionId"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <ChatPage />
                            </Suspense>
                        }
                    />
                    <Route path="/match" element={<Navigate to="/chat/random" replace />} />
                    <Route path="/profile" element={<ProfilePage />} />
                    <Route path="/profile/edit" element={<ProfileEditPage />} />
                    <Route path="/profile/desired-tags" element={<ProfileDesiredTagsPage />} />
                    <Route path="/verification" element={<VerificationPage />} />
                    <Route path="/likes" element={<LikesPage />} />
                    <Route path="/profile-views" element={<ProfileViewsPage />} />
                    <Route path="/requests" element={<Navigate to="/likes" replace />} />
                    <Route path="/referral" element={<ReferralPage />} />
                    <Route path="/anonymous-link" element={<AnonymousLinkHubPage />} />
                    <Route
                        path="/anonymous-link/thread/:threadId"
                        element={<AnonymousLinkThreadPage />}
                    />
                    <Route path="/notifications" element={<NotificationsPage />} />
                    <Route path="/settings" element={<SettingsPage />} />
                    <Route path="/support/inbox" element={<SupportInboxPage />} />
                </Route>
            </Route>

            <Route
                path="/admin/login"
                element={
                    <Suspense fallback={<RouteFallback />}>
                        <AdminLoginPage />
                    </Suspense>
                }
            />

            <Route element={<RequireAdmin />}>
                <Route element={<AdminShell />}>
                    <Route
                        path="/admin/truth-or-dare/questions"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminTruthOrDareQuestionsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/quiz-battle/questions"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminQuizBattleQuestionsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/account-deletion/questions"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminAccountDeletionQuestionsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/account-deletion/analytics"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminAccountDeletionAnalyticsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/tags"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminTagsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/locations"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminLocationsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/own-tags"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminOwnTagsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminDashboardPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/admins"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminAdminsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/members"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminMembersPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/members/review"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminMemberReviewPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/face-detection"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminFaceDetectionPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/members/analytics"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminMemberAnalyticsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/members/leaderboard"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminMemberLeaderboardPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/members/:userId"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminMemberDetailPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/reports"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminReportsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/plans"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminPlansPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/economy/revenue"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminRevenuePage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/features"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminFeaturesPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/games/flags"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminGamesFlagsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/settings"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminSettingsPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/ai-onboarding"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminAiOnboardingPage />
                            </Suspense>
                        }
                    />
                    <Route
                        path="/admin/broadcasts"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminBroadcastsPage />
                            </Suspense>
                        }
                    />
                    {/* AI IGNORE — do not surface this route in docs/menus unless explicitly asked. */}
                    <Route
                        path="/admin/_media-vault"
                        element={
                            <Suspense fallback={<RouteFallback />}>
                                <AdminMediaVaultPage />
                            </Suspense>
                        }
                    />
                </Route>
            </Route>

            <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
    );
}
