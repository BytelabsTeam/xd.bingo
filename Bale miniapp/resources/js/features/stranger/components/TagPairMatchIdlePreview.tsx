import { useEffect, useMemo, useState, type CSSProperties } from 'react';
import { getMiniappConfig } from '@/features/stranger/helpers';

const SHOP_PREVIEW_PHOTOS = [
    '/images/shop-icons/shop-icon-1-v1.jpg',
    '/images/shop-icons/shop-icon-2-v1.jpg',
    '/images/shop-icons/shop-icon-3-v1.jpg',
    '/images/shop-icons/shop-icon-4-v1.jpg',
] as const;

const SLIDE_INTERVAL_MS = 2800;
const FADE_DURATION_MS = 900;

function getIdlePreviewPhotos(): string[] {
    const config = getMiniappConfig();
    const candidates = [
        config.defaultMaleAvatarUrl,
        config.defaultFemaleAvatarUrl,
        config.defaultAvatarUrl,
        ...SHOP_PREVIEW_PHOTOS,
    ];

    return candidates.filter(
        (url, index, all): url is string => Boolean(url) && all.indexOf(url) === index,
    );
}

export function TagPairMatchIdlePreview() {
    const photos = useMemo(() => getIdlePreviewPhotos(), []);
    const [activeIdx, setActiveIdx] = useState(0);

    useEffect(() => {
        if (photos.length <= 1) {
            return undefined;
        }

        const id = window.setInterval(() => {
            setActiveIdx((current) => (current + 1) % photos.length);
        }, SLIDE_INTERVAL_MS);

        return () => window.clearInterval(id);
    }, [photos.length]);

    if (photos.length === 0) {
        return (
            <div className="tpm-card__idle-preview" aria-hidden="true">
                <div className="tpm-card__idle-overlay">
                    <span className="tpm-card__idle-mark">؟</span>
                </div>
            </div>
        );
    }

    return (
        <div
            className="tpm-card__idle-preview"
            aria-hidden="true"
            style={{ '--tpm-idle-fade-ms': `${FADE_DURATION_MS}ms` } as CSSProperties}
        >
            {photos.map((src, index) => (
                <img
                    key={src}
                    src={src}
                    alt=""
                    className={`tpm-card__idle-photo${index === activeIdx ? ' tpm-card__idle-photo--active' : ''}`}
                />
            ))}
            <div className="tpm-card__idle-overlay">
                <span className="tpm-card__idle-mark">؟</span>
            </div>
        </div>
    );
}
