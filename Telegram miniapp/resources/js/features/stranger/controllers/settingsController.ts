import { openDeleteAccount } from './deleteAccountController';
import { showScreen } from './navigationController';

export function openSettings(): void {
    showScreen('settings');
}

export { openDeleteAccount };
