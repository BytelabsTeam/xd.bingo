import type { AiOnboardingPhoto } from '@/platform/api/types';

/**
 * In-flight upload preview only. Accepted photos belong in the Core transcript
 * (`messages[]` with content_type=image) so they stay in chronological order.
 */
export function OnboardingPhotoBubble({
    pendingPreviewUrl,
}: {
    photos?: AiOnboardingPhoto[];
    pendingPreviewUrl?: string | null;
}) {
    if (!pendingPreviewUrl) {
        return null;
    }

    return (
        <div className="ai-ob-row ai-ob-row--user">
            <div className="ai-ob-bubble ai-ob-bubble--user ai-ob-bubble--photo ai-ob-bubble--photo-pending">
                <img src={pendingPreviewUrl} alt="" className="ai-ob-photo-thumb" />
            </div>
        </div>
    );
}
