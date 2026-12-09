/**
 * Bridges RealtimeProvider connection state to api-client for member RPC.
 */

let memberRpcReady = false;

export function setMemberRpcReady(ready: boolean): void {
    memberRpcReady = ready;
}

export function isMemberRpcReady(): boolean {
    return memberRpcReady;
}
