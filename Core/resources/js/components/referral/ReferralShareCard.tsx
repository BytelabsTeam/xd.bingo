import { Copy, Share2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useToast } from '@/components/ui/toast';
import type { ReferralCode } from '@/types/api';

interface ReferralShareCardProps {
    data: ReferralCode;
}

export function ReferralShareCard({ data }: ReferralShareCardProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const shareUrl = data.share_url ?? data.share_urls.Web ?? Object.values(data.share_urls)[0] ?? '';

    const copyCode = async () => {
        await navigator.clipboard.writeText(data.referral_code);
        toast({ title: t('referral.copied') });
    };

    const copyLink = async () => {
        await navigator.clipboard.writeText(shareUrl);
        toast({ title: t('referral.linkCopied') });
    };

    const share = async () => {
        if (navigator.share) {
            try {
                await navigator.share({
                    title: t('referral.shareTitle'),
                    text: t('referral.shareText', { code: data.referral_code }),
                    url: shareUrl,
                });
                return;
            } catch {
                /* fall through to copy */
            }
        }
        await copyLink();
    };

    return (
        <Card className="border-brand/20 bg-brand/5">
            <CardContent className="space-y-4 p-5">
                <div>
                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                        {t('referral.yourCode')}
                    </p>
                    <p className="mt-1 font-mono text-2xl font-bold tracking-wider text-brand">
                        {data.referral_code}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" size="sm" onClick={() => void copyCode()}>
                        <Copy className="h-4 w-4" />
                        {t('referral.copyCode')}
                    </Button>
                    <Button size="sm" onClick={() => void share()}>
                        <Share2 className="h-4 w-4" />
                        {t('referral.share')}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
