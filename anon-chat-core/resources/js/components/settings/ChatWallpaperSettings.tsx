import { useRef, useState } from 'react';
import { ImagePlus, Loader2, X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { useChatWallpaper } from '@/hooks/useChatWallpaper';
import {
    CHAT_WALLPAPER_COLORS,
    CHAT_WALLPAPER_PATTERNS,
    processWallpaperImageFile,
    type ChatWallpaperColor,
    type ChatWallpaperPattern,
} from '@/lib/chat-wallpaper';
import { cn } from '@/lib/utils';
import { useToast } from '@/components/ui/toast';

function WallpaperPreview({
    pattern,
    color,
    className,
}: {
    pattern: ChatWallpaperPattern;
    color: ChatWallpaperColor;
    className?: string;
}) {
    return (
        <div
            className={cn('chat-wp-surface h-full w-full rounded-lg ring-1 ring-border/60', className)}
            data-chat-wp-pattern={pattern}
            data-chat-wp-color={color}
        />
    );
}

export function ChatWallpaperSettings() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const { settings, update } = useChatWallpaper();
    const fileRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);

    const handleFile = async (file: File | undefined) => {
        if (!file) return;
        setUploading(true);
        try {
            const dataUrl = await processWallpaperImageFile(file);
            update({ customImageDataUrl: dataUrl, pattern: settings.pattern });
            toast({ title: t('chat.wallpaper.photoAdded') });
        } catch (err) {
            const key =
                err instanceof Error && err.message === 'too_large'
                    ? 'chat.wallpaper.photoTooLarge'
                    : 'chat.wallpaper.photoError';
            toast({ title: t(key), variant: 'destructive' });
        } finally {
            setUploading(false);
            if (fileRef.current) fileRef.current.value = '';
        }
    };

    const clearPhoto = () => {
        update({ customImageDataUrl: null });
        toast({ title: t('chat.wallpaper.photoRemoved') });
    };

    return (
        <div className="space-y-4">
            <p className="text-sm text-muted-foreground">{t('chat.wallpaper.description')}</p>

            <div>
                <p className="mb-2 text-sm font-medium">{t('chat.wallpaper.colors')}</p>
                <div className="flex flex-wrap gap-2">
                    {CHAT_WALLPAPER_COLORS.map((c) => (
                        <button
                            key={c.id}
                            type="button"
                            title={t(`chat.wallpaper.color.${c.id}`)}
                            onClick={() => update({ color: c.id, customImageDataUrl: null })}
                            className={cn(
                                'h-9 w-9 rounded-full ring-2 ring-offset-2 ring-offset-background transition-transform hover:scale-105',
                                settings.color === c.id && !settings.customImageDataUrl
                                    ? 'ring-brand'
                                    : 'ring-transparent',
                            )}
                            style={{ backgroundColor: c.swatch }}
                        />
                    ))}
                </div>
            </div>

            <div>
                <p className="mb-2 text-sm font-medium">{t('chat.wallpaper.patterns')}</p>
                <div className="grid grid-cols-3 gap-2">
                    {CHAT_WALLPAPER_PATTERNS.map((p) => (
                        <button
                            key={p.id}
                            type="button"
                            onClick={() => update({ pattern: p.id, customImageDataUrl: null })}
                            className={cn(
                                'overflow-hidden rounded-xl ring-2 transition-all hover:scale-[1.02]',
                                settings.pattern === p.id && !settings.customImageDataUrl
                                    ? 'ring-brand'
                                    : 'ring-border/50',
                            )}
                        >
                            <div className="h-16">
                                <WallpaperPreview pattern={p.id} color={settings.color} />
                            </div>
                            <span className="block truncate px-1 py-1.5 text-center text-[11px] font-medium">
                                {t(p.labelKey)}
                            </span>
                        </button>
                    ))}
                </div>
            </div>

            <div>
                <p className="mb-2 text-sm font-medium">{t('chat.wallpaper.customPhoto')}</p>
                <p className="mb-3 text-xs text-muted-foreground">{t('chat.wallpaper.customPhotoHint')}</p>
                <div className="flex flex-wrap gap-2">
                    <input
                        ref={fileRef}
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={(e) => void handleFile(e.target.files?.[0])}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={uploading}
                        onClick={() => fileRef.current?.click()}
                    >
                        {uploading ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                            <ImagePlus className="h-4 w-4" />
                        )}
                        {t('chat.wallpaper.choosePhoto')}
                    </Button>
                    {settings.customImageDataUrl && (
                        <Button type="button" variant="ghost" size="sm" onClick={clearPhoto}>
                            <X className="h-4 w-4" />
                            {t('chat.wallpaper.removePhoto')}
                        </Button>
                    )}
                </div>
                {settings.customImageDataUrl && (
                    <div
                        className="chat-wp-surface chat-wp-surface--custom mt-3 h-24 overflow-hidden rounded-xl ring-1 ring-border"
                        style={{
                            backgroundImage: `url(${settings.customImageDataUrl})`,
                            backgroundSize: 'cover',
                            backgroundPosition: 'center',
                        }}
                    />
                )}
            </div>
        </div>
    );
}
