import type { ChatProductLine } from '@/types/api';

export function chatSubtitle(
    productLine: ChatProductLine | undefined,
    t: (key: string) => string,
): string {
    switch (productLine) {
        case 'RandomMatch':
            return t('chat.randomMatchChat');
        case 'AnonymousLink':
            return t('chat.anonymousLinkChat');
        case 'DirectRequest':
            return t('chat.directRequestChat');
        case 'DirectChat':
            return t('chat.directChatChat');
        case 'Support':
            return t('chat.supportChat');
        default:
            return t('chat.title');
    }
}
