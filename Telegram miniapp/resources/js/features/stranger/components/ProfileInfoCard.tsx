import type { ExtendedProfile } from '../state/strangerStore';

interface ProfileInfoCardProps {
    profile: ExtendedProfile;
}

export function ProfileInfoCard({ profile }: ProfileInfoCardProps) {
    const rows: { label: string; value: string }[] = [];

    if (profile.gender_label) {
        rows.push({ label: 'جنسیت', value: profile.gender_label });
    }
    if (profile.age) {
        rows.push({ label: 'سن', value: `${profile.age} سال` });
    }
    if (profile.height != null) {
        rows.push({ label: 'قد', value: `${profile.height} سانتی‌متر` });
    }
    if (profile.province && profile.city) {
        rows.push({
            label: 'محل سکونت',
            value: `${profile.province.name_fa} · ${profile.city.name_fa}`,
        });
    }
    if (profile.mbti) {
        rows.push({ label: 'MBTI', value: profile.mbti });
    }

    if (rows.length === 0) {
        rows.push({ label: 'پروفایل', value: 'اطلاعات تکمیلی ثبت نشده' });
    }

    return (
        <div className="profile-info-card" id="profile-info-card">
            {rows.map((row) => (
                <div key={row.label} className="profile-info-row">
                    <span className="profile-info-value">{row.value}</span>
                    <span className="profile-info-label">{row.label}</span>
                </div>
            ))}
        </div>
    );
}
