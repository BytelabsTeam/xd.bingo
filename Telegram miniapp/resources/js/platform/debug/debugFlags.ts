import {
    enableDebugCollection,
    useDebugStore,
} from './debugStore';

export function isBetaUser(): boolean {
    return useDebugStore.getState().isBetaUser;
}

export function isAdminUser(): boolean {
    return useDebugStore.getState().isAdminUser;
}

/** Admin or beta — may self-serve full AI onboarding restart. */
export function canFullRestartOnboarding(): boolean {
    const state = useDebugStore.getState();
    return state.isAdminUser || state.isBetaUser;
}

/** Debug panel is visible for all users while production has no real traffic. */
export function isBetaDebugEnabled(): boolean {
    return true;
}

/** Records beta status from API; does not gate the debug panel. */
export function setBetaUser(isBeta: boolean): void {
    useDebugStore.getState().setBetaUser(isBeta);
    enableDebugCollection();
}

export function setAdminUser(isAdmin: boolean): void {
    useDebugStore.getState().setAdminUser(isAdmin);
    enableDebugCollection();
}
