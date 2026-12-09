const preloadedThumbnails = new Set<string>();
const preloadedFull = new Set<string>();

export function preloadChatImageThumbnail(url: string): void {
    if (!url || preloadedThumbnails.has(url)) {
        return;
    }

    preloadedThumbnails.add(url);

    const image = new Image();
    image.decoding = 'async';
    image.src = url;
}

export function preloadChatImageFull(url: string, highPriority = false): Promise<boolean> {
    if (!url) {
        return Promise.resolve(false);
    }

    if (preloadedFull.has(url)) {
        return Promise.resolve(true);
    }

    preloadedFull.add(url);

    return new Promise((resolve) => {
        const image = new Image();
        image.decoding = 'async';
        if (highPriority) {
            image.fetchPriority = 'high';
        }

        const finish = (ok: boolean) => resolve(ok);

        image.onload = () => {
            if (typeof image.decode === 'function') {
                void image
                    .decode()
                    .then(() => finish(true))
                    .catch(() => finish(true));
                return;
            }

            finish(true);
        };

        image.onerror = () => finish(false);
        image.src = url;
    });
}

/** @deprecated Use preloadChatImageThumbnail or preloadChatImageFull */
export function preloadChatImageUrls(urls: string[]): void {
    for (const url of urls) {
        preloadChatImageThumbnail(url);
    }
}
