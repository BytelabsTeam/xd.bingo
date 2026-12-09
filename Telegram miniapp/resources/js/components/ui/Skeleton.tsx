import { createPortal } from 'react-dom';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

/* Instagram-style skeleton loaders for all data-fetching screens */

function S({ cls }: { cls: string }) {
    return <div className={`sk ${cls}`} aria-hidden="true" />;
}

/* ── Single user card row skeleton ── */
function UserCardSkeleton({ variant = 'user' }: { variant?: 'user' | 'request' }) {
    return (
        <div className="sk-user-card sk-item" aria-hidden="true">
            {variant === 'request' ? (
                <div className="sk-req-actions">
                    <S cls="sk-req-btn" />
                    <S cls="sk-req-btn" />
                </div>
            ) : (
                <S cls="sk-action" />
            )}
            <div className="sk-body">
                <S cls="sk-line sk-line--name" />
                <S cls="sk-line sk-line--meta" />
            </div>
            <S cls="sk-avatar" />
        </div>
    );
}

/* ── List of user card skeletons ── */
export function UserListSkeleton({ count = 5, variant = 'user' }: { count?: number; variant?: 'user' | 'request' }) {
    return (
        <div className="users-list" role="list" aria-busy="true">
            {Array.from({ length: count }, (_, i) => (
                <UserCardSkeleton key={i} variant={variant} />
            ))}
        </div>
    );
}

/* ── Single grid card skeleton ── */
function GridCardSkeleton() {
    return (
        <div className="sk-gd-card" aria-hidden="true">
            <S cls="sk sk-gd-photo" />
            <div className="sk-gd-info">
                <S cls="sk-line sk-line--name" />
                <S cls="sk-line sk-line--short" />
            </div>
            <div className="sk-gd-actions">
                <S cls="sk-gd-btn" />
                <S cls="sk-gd-btn" />
            </div>
        </div>
    );
}

/* ── Grid discovery skeleton (2-column) ── */
export function GridDiscoverySkeleton({ count = 4 }: { count?: number }) {
    return (
        <div className="gd-wrap">
            <div className="sk-gd-wrap" aria-busy="true">
                {Array.from({ length: count }, (_, i) => (
                    <GridCardSkeleton key={i} />
                ))}
            </div>
        </div>
    );
}

/* ── Card discovery skeleton (mirrors brutal dc-brutal layout) ── */
export function CardDiscoverySkeleton() {
    // Discover stays mounted under other tabs; never portal a full-screen skeleton
    // onto body unless discovery is the visible surface (same gate as CardDiscovery).
    const discoveryPortalActive = useStrangerStore(
        (s) => s.currentScreen === 'users' && s.activeBottomTab === 'discover',
    );

    if (!discoveryPortalActive) {
        return null;
    }

    const skeleton = (
        <div className="sk-cd-brutal" aria-busy="true">
            <header className="sk-cd-brutal__header">
                <S cls="sk-cd-brutal__search" />
                <S cls="sk-cd-brutal__progress" />
                <S cls="sk-cd-brutal__boost" />
            </header>

            <div className="sk-cd-brutal__stage">
                <div className="sk-cd-brutal__stack">
                    <div className="sk-cd-brutal__peek sk-cd-brutal__peek--2" aria-hidden="true" />
                    <div className="sk-cd-brutal__peek sk-cd-brutal__peek--1" aria-hidden="true" />
                    <div className="sk-cd-brutal__card" aria-hidden="true">
                        <div className="sk-cd-brutal__photo sk">
                            <div className="sk-cd-brutal__info">
                                <S cls="sk-cd-brutal__name" />
                                <S cls="sk-cd-brutal__place" />
                            </div>
                        </div>
                        <div className="sk-cd-brutal__actions">
                            <S cls="sk-cd-brutal__action sk-cd-brutal__action--pass" />
                            <S cls="sk-cd-brutal__action sk-cd-brutal__action--message" />
                            <S cls="sk-cd-brutal__action sk-cd-brutal__action--like" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );

    // Same as CardDiscovery: escape `.screen.active` transform so fixed layout is viewport-relative.
    if (typeof document === 'undefined') {
        return skeleton;
    }
    return createPortal(skeleton, document.body);
}

/* ── Single wallet ledger item skeleton ── */
function WalletLedgerItemSkeleton() {
    return (
        <div className="sk-ledger-item sk-item" aria-hidden="true">
            <S cls="sk-ledger-icon" />
            <div className="sk-ledger-body">
                <S cls="sk-line sk-line--mid" />
                <S cls="sk-line sk-line--short" />
            </div>
            <S cls="sk-ledger-amount" />
        </div>
    );
}

/* ── Wallet ledger list skeleton ── */
export function WalletLedgerSkeleton({ count = 6 }: { count?: number }) {
    return (
        <div className="wallet-ledger-list" role="list" aria-busy="true">
            {Array.from({ length: count }, (_, i) => (
                <WalletLedgerItemSkeleton key={i} />
            ))}
        </div>
    );
}

/* ── Single blocked user card skeleton ── */
function BlockedUserCardSkeleton() {
    return (
        <div className="sk-blocked-card sk-item" aria-hidden="true">
            <S cls="sk-blocked-avatar" />
            <div className="sk-blocked-body">
                <S cls="sk-line sk-line--name" />
                <S cls="sk-line sk-line--short" />
            </div>
            <S cls="sk-blocked-btn" />
        </div>
    );
}

/* ── Blocked users list skeleton ── */
export function BlockedUsersSkeleton({ count = 5 }: { count?: number }) {
    return (
        <div className="users-list" role="list" aria-busy="true">
            {Array.from({ length: count }, (_, i) => (
                <BlockedUserCardSkeleton key={i} />
            ))}
        </div>
    );
}

/* ── Chat session card skeleton ── */
function ChatSessionCardSkeleton() {
    return (
        <div className="sk-chat-session sk-item" aria-hidden="true">
            <S cls="sk-chat-avatar" />
            <div className="sk-chat-body">
                <S cls="sk-line sk-line--name" />
                <S cls="sk-line sk-line--mid" />
                <div className="sk-chat-meta">
                    <S cls="sk-chat-badge" />
                    <S cls="sk-line sk-line--short" />
                </div>
            </div>
            <S cls="sk-chat-pin" />
        </div>
    );
}

/* ── Chat sessions list skeleton ── */
export function ChatSessionListSkeleton({ count = 6 }: { count?: number }) {
    return (
        <div className="chat-sessions-list" role="list" aria-busy="true">
            {Array.from({ length: count }, (_, i) => (
                <ChatSessionCardSkeleton key={i} />
            ))}
        </div>
    );
}

/* ── Edit profile screen skeleton (mirrors brutal ep-brutal layout) ── */
export function EditProfileScreenSkeleton() {
    return (
        <section
            className="screen active edit-profile-screen edit-profile-screen--brutal sk-edit-brutal"
            aria-busy="true"
        >
            <div className="sk-edit-brutal__form">
                <div className="sk-edit-brutal__header">
                    <S cls="sk-edit-brutal__icon-btn" />
                    <S cls="sk-edit-brutal__title" />
                    <S cls="sk-edit-brutal__icon-btn" />
                </div>

                <div className="sk-edit-brutal__photos">
                    <div className="sk-edit-brutal__photo-card sk" aria-hidden="true" />
                </div>

                <div className="sk-edit-brutal__divider" aria-hidden="true" />
                <S cls="sk-edit-brutal__section-label" />
                <S cls="sk-line sk-line--mid" />

                <S cls="sk-edit-brutal__field" />
                <S cls="sk-edit-brutal__field sk-edit-brutal__field--bio" />
                <S cls="sk-edit-brutal__field" />

                <S cls="sk-edit-brutal__tags" />

                <div className="sk-edit-brutal__divider" aria-hidden="true" />
                <S cls="sk-edit-brutal__section-label" />
                <S cls="sk-line sk-line--mid" />

                <div className="sk-edit-brutal__row">
                    <S cls="sk-edit-brutal__field" />
                    <S cls="sk-edit-brutal__field" />
                </div>
            </div>
        </section>
    );
}

/* ── Profile screen skeleton (full-bleed photo + info) ── */
export function ProfileScreenSkeleton() {
    return (
        <section
            id="screen-profile"
            className="screen screen-profile pv2-screen active sk-profile"
            aria-busy="true"
        >
            <S cls="sk-profile-photo" />
            <div className="sk-profile-info">
                <div className="sk-profile-name-row">
                    <S cls="sk-profile-name" />
                    <S cls="sk-profile-gender" />
                </div>
                <S cls="sk-line sk-line--short" />
                <S cls="sk-line sk-line--full" />
                <S cls="sk-line sk-line--mid" />
                <div className="sk-profile-actions">
                    <S cls="sk-profile-btn" />
                    <S cls="sk-profile-btn" />
                </div>
            </div>
        </section>
    );
}
