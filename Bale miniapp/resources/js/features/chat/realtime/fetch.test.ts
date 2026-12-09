import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    cancelFetchRequest,
    createRequestId,
    RealtimeFetchError,
    settleFetchFailure,
    settleFetchSuccess,
    waitForFetchResponse,
} from './fetch';

describe('realtime fetch correlation', () => {
    afterEach(() => {
        vi.useRealTimers();
    });

    it('resolves waitForFetchResponse when settleFetchSuccess matches request_id', async () => {
        const requestId = createRequestId();
        const pending = waitForFetchResponse<{ request_id: string; data: number[] }>(requestId);
        settleFetchSuccess(requestId, { request_id: requestId, data: [1, 2] });
        await expect(pending).resolves.toEqual({ request_id: requestId, data: [1, 2] });
    });

    it('rejects on settleFetchFailure', async () => {
        const requestId = createRequestId();
        const pending = waitForFetchResponse(requestId);
        settleFetchFailure({
            request_id: requestId,
            error_code: 'forbidden',
            message: 'denied',
        });
        await expect(pending).rejects.toBeInstanceOf(RealtimeFetchError);
        await expect(pending).rejects.toMatchObject({ errorCode: 'forbidden', message: 'denied' });
    });

    it('times out when no reply arrives', async () => {
        vi.useFakeTimers();
        const requestId = createRequestId();
        const pending = waitForFetchResponse(requestId, 100);
        const assertion = expect(pending).rejects.toBeInstanceOf(RealtimeFetchError);
        await vi.advanceTimersByTimeAsync(100);
        await assertion;
    });

    it('cancelFetchRequest rejects the pending waiter', async () => {
        const requestId = createRequestId();
        const pending = waitForFetchResponse(requestId);
        cancelFetchRequest(requestId);
        await expect(pending).rejects.toMatchObject({ message: 'Realtime fetch cancelled' });
    });

    it('ignores settle without request_id', async () => {
        vi.useFakeTimers();
        const requestId = createRequestId();
        const pending = waitForFetchResponse(requestId, 50);
        settleFetchSuccess(undefined, { data: [] });
        const assertion = expect(pending).rejects.toBeInstanceOf(RealtimeFetchError);
        await vi.advanceTimersByTimeAsync(50);
        await assertion;
    });
});
