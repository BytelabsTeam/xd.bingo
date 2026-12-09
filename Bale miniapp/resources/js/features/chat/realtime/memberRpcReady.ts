/** Tracks whether private-user channel is subscribed and can accept client-member-rpc. */

let memberRpcReady = false;
const readyWaiters = new Set<() => void>();

export function setMemberRpcReady(ready: boolean): void {
    memberRpcReady = ready;
    if (ready) {
        for (const wake of Array.from(readyWaiters)) {
            readyWaiters.delete(wake);
            wake();
        }
    }
}

export function isMemberRpcReady(): boolean {
    return memberRpcReady;
}

/** Resolves when the user channel can accept member RPC (queues across reconnect). */
export function waitUntilMemberRpcReady(): Promise<void> {
    if (memberRpcReady) {
        return Promise.resolve();
    }

    return new Promise((resolve) => {
        const wake = (): void => {
            readyWaiters.delete(wake);
            resolve();
        };
        readyWaiters.add(wake);
        if (memberRpcReady) {
            wake();
        }
    });
}
