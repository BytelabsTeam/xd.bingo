import { useEffect, useState } from 'react';
import { getDefaultAvatarUrl, getDeletedAvatarUrl } from '@/features/stranger/helpers';
import { isPartnerAccountDeleted } from '@/platform/errors/partnerDeleted';
import type { ChatPartner } from '../types';
import { resolvePartnerAvatar } from '../lib/avatar';

export function InboxPartnerAvatar({
    partner,
    alt,
    className = 'chat-inbox-row__avatar',
}: {
    partner?: ChatPartner | null;
    alt: string;
    className?: string;
}) {
    const [failed, setFailed] = useState(false);
    const deleted = isPartnerAccountDeleted(partner?.account_status);
    const resolved = resolvePartnerAvatar(partner);
    const fallback = deleted
        ? getDeletedAvatarUrl()
        : getDefaultAvatarUrl(partner?.gender ?? undefined);
    const src = failed ? fallback : resolved;

    // A prior 404 must not stick after enrichment / Core URL rewrite supplies a new src.
    useEffect(() => {
        setFailed(false);
    }, [resolved, partner?.id]);

    return (
        <img
            className={className}
            src={src}
            alt={alt}
            loading="lazy"
            onError={() => {
                setFailed(true);
            }}
        />
    );
}
