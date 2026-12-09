import { useEffect, useMemo, useRef } from 'react';
import { chatApi } from '../api';
import type { ChatMessage } from '../types';

const BATCH_SIZE = 50;

export function collectImageRefsNeedingHydration(messages: ChatMessage[]): string[] {
    const refs: string[] = [];

    for (const message of messages) {
        if (message.content_type !== 'Media' || message.media_kind !== 'Image' || !message.media_ref) {
            continue;
        }

        if (message.media_state === 'locked' || message.media_state === 'expired') {
            continue;
        }

        if (message.thumbnail_url) {
            continue;
        }

        refs.push(message.media_ref);
    }

    return [...new Set(refs)];
}

function preloadImageUrls(urls: string[]): void {
    for (const url of urls) {
        if (!url) {
            continue;
        }
        const img = new Image();
        img.decoding = 'async';
        img.src = url;
    }
}

export function useChatMediaUrlHydration(
    sessionId: number | null,
    messages: ChatMessage[],
    mergeMediaUrls: (urlMap: Record<string, { media_url?: string | null; thumbnail_url?: string | null }>) => void,
    enabled = true,
): void {
    const hydratedRefs = useRef(new Set<string>());
    const mergeMediaUrlsRef = useRef(mergeMediaUrls);

    mergeMediaUrlsRef.current = mergeMediaUrls;

    const refsNeedingHydration = useMemo(
        () => collectImageRefsNeedingHydration(messages),
        [messages],
    );

    const refsKey = useMemo(() => refsNeedingHydration.join('\0'), [refsNeedingHydration]);

    useEffect(() => {
        hydratedRefs.current.clear();
    }, [sessionId]);

    useEffect(() => {
        if (!sessionId || !enabled || refsNeedingHydration.length === 0) {
            return;
        }

        let cancelled = false;

        const hydrateAll = async (): Promise<void> => {
            const pending = refsNeedingHydration.filter((ref) => !hydratedRefs.current.has(ref));

            for (let offset = 0; offset < pending.length; offset += BATCH_SIZE) {
                if (cancelled) {
                    return;
                }

                const batch = pending.slice(offset, offset + BATCH_SIZE);

                try {
                    const response = await chatApi.resolveMediaUrls(sessionId, batch);

                    if (cancelled) {
                        return;
                    }

                    batch.forEach((ref) => hydratedRefs.current.add(ref));
                    mergeMediaUrlsRef.current(response.urls ?? {});
                    preloadImageUrls(
                        batch
                            .map((ref) => response.urls?.[ref]?.thumbnail_url ?? response.urls?.[ref]?.media_url)
                            .filter((url): url is string => Boolean(url)),
                    );
                } catch {
                    if (cancelled) {
                        return;
                    }
                }
            }
        };

        void hydrateAll();

        return () => {
            cancelled = true;
        };
    }, [sessionId, enabled, refsKey, refsNeedingHydration]);
}
