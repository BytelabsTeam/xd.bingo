// Bridge so non-component controllers can drive react-router navigation.
// Registered once from <NavigatorBridge/> in App.

export type NavigateToOptions = {
    replace?: boolean;
    state?: Record<string, unknown>;
};

type NavigateFn = (to: string, options?: NavigateToOptions) => void;

let navigateFn: NavigateFn | null = null;

export function setNavigator(fn: NavigateFn): void {
    navigateFn = fn;
}

export function navigateTo(to: string, options?: NavigateToOptions): void {
    if (navigateFn) {
        navigateFn(to, options);
    } else if (options?.replace) {
        window.location.replace(to);
    } else {
        window.location.assign(to);
    }
}
