import { getToken } from '@/lib/auth';

export class ChatMediaDownloadError extends Error {
    constructor(public readonly status: number) {
        super(`Chat media download failed with status ${status}`);
        this.name = 'ChatMediaDownloadError';
    }
}

export type ChatMediaDownloadProgress = {
    loaded: number;
    total: number | null;
    percent: number | null;
};

export async function downloadChatMediaImage(
    url: string,
    options?: {
        signal?: AbortSignal;
        onProgress?: (progress: ChatMediaDownloadProgress) => void;
    },
): Promise<Blob> {
    const token = getToken();

    const response = await fetch(url, {
        signal: options?.signal,
        headers: {
            Accept: 'image/*',
            ...(token ? { Authorization: `Bearer ${token}` } : {}),
        },
    });

    if (!response.ok) {
        throw new ChatMediaDownloadError(response.status);
    }

    const contentLengthHeader = response.headers.get('Content-Length');
    const total = contentLengthHeader ? Number.parseInt(contentLengthHeader, 10) : null;
    const body = response.body;

    if (!body || !options?.onProgress) {
        return await response.blob();
    }

    const reader = body.getReader();
    const chunks: BlobPart[] = [];
    let loaded = 0;

    while (true) {
        const { done, value } = await reader.read();

        if (done) {
            break;
        }

        if (value) {
            chunks.push(value);
            loaded += value.byteLength;
            options.onProgress({
                loaded,
                total: Number.isFinite(total) ? total : null,
                percent:
                    total && total > 0
                        ? Math.min(100, Math.round((loaded / total) * 100))
                        : null,
            });
        }
    }

    return new Blob(chunks, {
        type: response.headers.get('Content-Type') ?? 'image/jpeg',
    });
}
