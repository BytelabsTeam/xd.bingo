export function isAppDebug(): boolean {
    return Boolean(window.__MINIAPP_CONFIG__?.appDebug);
}
