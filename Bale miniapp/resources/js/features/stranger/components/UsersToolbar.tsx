import { openPlans } from '@/features/stranger/controllers/plansController';
import { openEditProfile } from '@/features/stranger/controllers/editProfileController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { getDefaultAvatarUrl } from '../helpers';

export function UsersToolbar() {
    const cachedProfile = useStrangerStore((s) => s.cachedProfile);
    const defaultAvatar = getDefaultAvatarUrl(cachedProfile?.gender);

    return (
        <div className="users-toolbar">
            <div className="users-toolbar-row">
                <button
                    type="button"
                    className="users-toolbar-btn"
                    aria-label="ویرایش پروفایل من"
                    onClick={() => openEditProfile().catch(() => {})}
                >
                    <img
                        id="me-avatar"
                        key={cachedProfile?.avatar_url || defaultAvatar}
                        src={cachedProfile?.avatar_url || defaultAvatar}
                        alt="پروفایل من"
                        className="users-toolbar-avatar"
                    />
                    <span className="users-toolbar-info">
                        <span className="users-toolbar-name" id="me-display-name">
                            {cachedProfile?.display_name || '…'}
                        </span>
                        <span className="users-toolbar-sub">ویرایش پروفایل</span>
                    </span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18"
                         fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round"
                         strokeLinejoin="round" className="users-toolbar-arrow">
                        <polyline points="15 6 9 12 15 18"/>
                    </svg>
                </button>
                <button
                    type="button"
                    className="wallet-balance-box"
                    id="btn-open-plans"
                    aria-label="پلن‌های اشتراک"
                    onClick={() => openPlans()}
                >
                    <span className="wallet-balance-value" id="me-plan-link">پلن</span>
                    <span className="wallet-balance-label">اشتراک</span>
                </button>
            </div>
        </div>
    );
}
