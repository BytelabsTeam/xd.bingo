import { switchBottomTab } from './navigationController';
import { routes } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';

export function openTagPairMatchScreen(): void {
    switchBottomTab('tag-pair-match');
    navigateTo(routes.strangerChat);
}
