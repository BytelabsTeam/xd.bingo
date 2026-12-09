import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ImagePlus, X } from 'lucide-react';
import { adminBroadcastsApi } from '@/api/admin/broadcasts';
import { adminMembersApi } from '@/api/admin/members';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';

interface AdminSendMessageDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    memberId: number | null;
    memberName?: string | null;
}

export function AdminSendMessageDialog({
    open,
    onOpenChange,
    memberId,
    memberName,
}: AdminSendMessageDialogProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const fileRef = useRef<HTMLInputElement>(null);
    const [body, setBody] = useState('');
    const [mediaRef, setMediaRef] = useState<string | null>(null);
    const [mediaName, setMediaName] = useState<string | null>(null);
    const [uploading, setUploading] = useState(false);
    const [loading, setLoading] = useState(false);

    const close = () => {
        onOpenChange(false);
        setBody('');
        setMediaRef(null);
        setMediaName(null);
        if (fileRef.current) fileRef.current.value = '';
    };

    const handleFile = async (file: File | undefined) => {
        if (!file) return;
        setUploading(true);
        try {
            const stored = await adminBroadcastsApi.uploadMedia(file);
            setMediaRef(stored.media_ref);
            setMediaName(file.name);
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
            if (fileRef.current) fileRef.current.value = '';
        } finally {
            setUploading(false);
        }
    };

    const handleConfirm = async () => {
        if (!memberId || !body.trim()) return;

        setLoading(true);
        try {
            await adminMembersApi.sendMessage(memberId, {
                body: body.trim(),
                media_ref: mediaRef,
            });
            toast({ title: t('admin.members.sendMessageSuccess') });
            close();
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setLoading(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && close()}>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('admin.members.sendMessage')}</DialogTitle>
                </DialogHeader>

                <p className="text-sm text-muted-foreground">
                    {memberName
                        ? t('admin.members.sendMessageConfirmNamed', { name: memberName })
                        : t('admin.members.sendMessageConfirm')}
                </p>

                <textarea
                    className={cn(
                        'min-h-[120px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm',
                        'placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    )}
                    placeholder={t('admin.members.sendMessageBodyPlaceholder')}
                    value={body}
                    onChange={(e) => setBody(e.target.value)}
                    maxLength={4096}
                />

                <div className="flex flex-wrap items-center gap-2">
                    <input
                        ref={fileRef}
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime"
                        className="hidden"
                        onChange={(e) => void handleFile(e.target.files?.[0])}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={uploading || loading}
                        onClick={() => fileRef.current?.click()}
                    >
                        <ImagePlus className="h-4 w-4" />
                        {uploading ? t('common.loading') : t('admin.members.sendMessageAttach')}
                    </Button>
                    {mediaName && (
                        <span className="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-1 text-xs">
                            {mediaName}
                            <button
                                type="button"
                                className="text-muted-foreground hover:text-foreground"
                                onClick={() => {
                                    setMediaRef(null);
                                    setMediaName(null);
                                    if (fileRef.current) fileRef.current.value = '';
                                }}
                            >
                                <X className="h-3 w-3" />
                            </button>
                        </span>
                    )}
                </div>

                <DialogFooter>
                    <Button variant="outline" onClick={close} disabled={loading}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        onClick={() => void handleConfirm()}
                        disabled={loading || uploading || !body.trim()}
                    >
                        {loading ? t('common.loading') : t('admin.members.sendMessage')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
