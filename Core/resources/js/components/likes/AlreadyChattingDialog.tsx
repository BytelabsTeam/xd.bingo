import { MessageCircle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { profileApi } from '@/api/profile';
import { PublicProfileBody } from '@/components/profile/PublicProfileBody';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { PublicProfile } from '@/types/api';

interface AlreadyChattingDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    userId: number | null;
    chatSessionId: number | null;
    /** When the caller already has the unlocked profile (e.g. likes unlock). */
    profile?: PublicProfile | null;
    onGoToChat?: () => void;
}

export function AlreadyChattingDialog({
    open,
    onOpenChange,
    userId,
    chatSessionId,
    profile: profileProp,
    onGoToChat,
}: AlreadyChattingDialogProps) {
    const { t } = useTranslation();
    const navigate = useNavigate();

    const needsFetch = open && userId != null && !profileProp;
    const { data: fetchedProfile, isLoading, isError } = useQuery({
        queryKey: ['public-profile', userId],
        queryFn: () => profileApi.getPublic(userId!),
        enabled: needsFetch,
    });

    const profile = profileProp ?? fetchedProfile ?? null;

    const goToChat = () => {
        onGoToChat?.();
        onOpenChange(false);
        if (chatSessionId != null) {
            navigate(`/chat/${chatSessionId}`);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[85dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{t('likes.alreadyChattingTitle')}</DialogTitle>
                    <DialogDescription>{t('likes.alreadyChattingDesc')}</DialogDescription>
                </DialogHeader>

                <PublicProfileBody
                    profile={profile}
                    loading={needsFetch && isLoading}
                    error={needsFetch && isError}
                    showBio
                />

                <DialogFooter className="gap-2 sm:gap-0">
                    <Button variant="outline" onClick={() => onOpenChange(false)}>
                        {t('common.close')}
                    </Button>
                    <Button onClick={goToChat} disabled={chatSessionId == null}>
                        <MessageCircle className="h-4 w-4" />
                        {t('likes.goToExistingChat')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
