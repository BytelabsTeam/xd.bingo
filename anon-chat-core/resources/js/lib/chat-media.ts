import type { MediaKind } from '@/types/api';

export function inferMediaKind(file: File): MediaKind {
    if (file.type.startsWith('image/')) {
        return 'Image';
    }

    if (file.type.startsWith('video/')) {
        return 'Video';
    }

    if (
        file.type === 'audio/ogg' ||
        file.type === 'audio/opus' ||
        file.type === 'audio/webm' ||
        file.type === 'audio/mpeg' ||
        file.type === 'audio/mp4'
    ) {
        return 'Voice';
    }

    return 'Document';
}

export function createMediaPreviewUrl(file: File): string | null {
    if (file.type.startsWith('image/') || file.type.startsWith('video/')) {
        return URL.createObjectURL(file);
    }

    return null;
}

export function revokeMediaPreviewUrl(previewUrl: string | null): void {
    if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
    }
}
