import { apiGet, apiPut, apiRequest, apiUploadForm, ApiError } from '@/platform/api/client';
import { AI_ONBOARDING_API, AI_ONBOARDING_PLATFORM_API, CORE_API } from '@/platform/api/endpoints';
import {
    mapCoreProfile,
    mapOnboardingStatusToProfile,
    mergeUserProfiles,
} from '@/platform/api/coreMappers';
import { isAppDebug } from '@/platform/miniappConfig';
import {
    clearProfileHandoff,
    clearTagRestartSessionActive,
    saveProfileHandoff,
    setTagRestartCompleteHandoff,
    setTagRestartSessionActive,
    isTagRestartSessionActive,
} from '@/platform/lib/profileCache';
import {
    extractPendingAssistantReplies,
    shouldRecoverEmptyTurn,
} from '@/platform/lib/ai-onboarding-status';
import { getTelegramViewerId } from '@/platform/lib/viewerId';
import { validateDisplayName } from '@/platform/lib/displayName';
import type {
    AiOnboardingPhotoMutationResponse,
    AiOnboardingStatus,
    AiOnboardingTelegramCheckResponse,
    AiOnboardingTelegramImportResponse,
    OnboardingPhotoImportResult,
    UserProfile,
} from '@/platform/api/types';
import type { TelegramWebApp } from '@/platform/telegram/types';
import { assembleAppearanceEcho, assembleLookingForEcho, isReadyToComplete, mergeOnboardingStatus, resolveMaxProfilePhotos } from '../helpers';
import type { OnboardingRetryAction } from '../state/onboardingStore';
import { useOnboardingStore } from '../state/onboardingStore';
import { quickReplyLabel } from '../components/QuickReplyOptions';


const STARTED_FLAG_PREFIX = 'ai_onboarding_started:';
const BASE_DATA_FLAG_PREFIX = 'ai_onboarding_base_data:';
const CHAT_SESSION_KEY_PREFIX = 'ai_ob_chat_active:';

function startedFlagKey(telegramUserId: string): string {
    return `${STARTED_FLAG_PREFIX}${telegramUserId || 'anon'}`;
}

function baseDataFlagKey(telegramUserId: string): string {
    return `${BASE_DATA_FLAG_PREFIX}${telegramUserId || 'anon'}`;
}

function chatSessionKey(telegramUserId: string): string | null {
    if (!telegramUserId) {
        return null;
    }
    return `${CHAT_SESSION_KEY_PREFIX}${telegramUserId}`;
}

export function hasStartedBefore(telegramUserId: string): boolean {
    return localStorage.getItem(startedFlagKey(telegramUserId)) === '1';
}

/** True when the user has already submitted the 3 base-data fields on this device. */
export function hasBaseDataCollected(telegramUserId: string): boolean {
    return localStorage.getItem(baseDataFlagKey(telegramUserId)) === '1';
}

/** True when the user was actively in the chat view before the last page refresh. */
export function isChatSessionActive(telegramUserId: string): boolean {
    const key = chatSessionKey(telegramUserId);
    if (!key) {
        return false;
    }
    return sessionStorage.getItem(key) === '1';
}

function markStarted(telegramUserId: string): void {
    localStorage.setItem(startedFlagKey(telegramUserId), '1');
}

function markBaseDataCollected(telegramUserId: string): void {
    localStorage.setItem(baseDataFlagKey(telegramUserId), '1');
}

function markChatSessionActive(telegramUserId: string): void {
    const key = chatSessionKey(telegramUserId);
    if (key) {
        sessionStorage.setItem(key, '1');
    }
}

function clearChatSessionActive(telegramUserId: string): void {
    const key = chatSessionKey(telegramUserId);
    if (key) {
        sessionStorage.removeItem(key);
    }
}

function resolveLocale(_webApp: TelegramWebApp): string {
    return 'fa';
}

function isPlatformOnboardingPath(path: string): boolean {
    return path.startsWith('/photos/telegram-import')
        || path.startsWith('/photos/telegram-check');
}

async function callOnboardingApi<T>(
    webApp: TelegramWebApp,
    path: string,
    init: RequestInit = {},
): Promise<T> {
    const base = isPlatformOnboardingPath(path) ? AI_ONBOARDING_PLATFORM_API : AI_ONBOARDING_API;
    return apiRequest<T>(path, {
        ...init,
        headers: {
            'Accept-Language': resolveLocale(webApp),
            ...(init.headers as Record<string, string> | undefined),
        },
    }, base);
}

function needsStart(status: AiOnboardingStatus): boolean {
    if (status.onboarding_completed) {
        return false;
    }
    if (status.status === 'InProgress' && status.session_id != null) {
        return false;
    }
    if (status.session_kind === 'tag_restart' || status.session_kind === 'admin_forced') {
        return false;
    }
    return status.session_id == null;
}

export type TagRestartDisabledReason = 'incomplete' | 'used' | 'inProgress' | 'unavailable';

export function resolveTagRestartState(
    profile: Pick<UserProfile, 'onboarding_completed' | 'onboarding_tag_restart_available' | 'onboarding_tag_restart_used_at'> | null | undefined,
): { available: true; disabledReason: null } | { available: false; disabledReason: TagRestartDisabledReason } {
    const onboardingCompleted = profile?.onboarding_completed ?? false;
    const restartAvailable = profile?.onboarding_tag_restart_available ?? false;
    const restartUsedAt = profile?.onboarding_tag_restart_used_at ?? null;

    if (restartAvailable) {
        return { available: true, disabledReason: null };
    }

    if (!onboardingCompleted && restartUsedAt) {
        return { available: false, disabledReason: 'inProgress' };
    }

    if (!onboardingCompleted) {
        return { available: false, disabledReason: 'incomplete' };
    }

    if (restartUsedAt) {
        return { available: false, disabledReason: 'used' };
    }

    return { available: false, disabledReason: 'unavailable' };
}

function syncTagRestartSessionFlag(status: AiOnboardingStatus): void {
    if (status.session_kind === 'tag_restart' && !status.onboarding_completed) {
        setTagRestartSessionActive();
        return;
    }

    if (status.onboarding_completed) {
        clearTagRestartSessionActive();
    }
}

function isRetryableRequestError(err: unknown): boolean {
    if (err instanceof ApiError) {
        return err.status === 408 || err.status === 504 || err.status >= 500;
    }

    if (err instanceof TypeError) {
        return true;
    }

    if (err instanceof Error) {
        const msg = err.message.toLowerCase();
        return msg.includes('timeout')
            || msg.includes('timed out')
            || msg.includes('network')
            || msg.includes('fetch')
            || msg.includes('curl error');
    }

    return false;
}

function safeJsonStringify(value: unknown): string {
    try {
        return JSON.stringify(value, null, 2);
    } catch {
        return String(value);
    }
}

function describeRetryAction(action: OnboardingRetryAction | null): string {
    if (!action) {
        return 'null';
    }

    switch (action.kind) {
        case 'send_text':
            return `send_text(message=${JSON.stringify(action.message)})`;
        case 'send_own_tag_ids':
            return `send_own_tag_ids(ids=${JSON.stringify(action.ownTagIds)})`;
        case 'send_looking_for':
            return `send_looking_for(lookingFor=${JSON.stringify(action.lookingFor)})`;
        case 'submit_base_data':
            return `submit_base_data(displayName=${JSON.stringify(action.displayName)}, gender=${JSON.stringify(action.gender)}, birthDate=${JSON.stringify(action.birthDate)})`;
        case 'match_feedback':
            return `match_feedback(candidateId=${action.candidateId}, liked=${action.liked}, reason=${JSON.stringify(action.reason)})`;
        case 'import_telegram_photo':
            return 'import_telegram_photo()';
        case 'import_telegram_photos':
            return `import_telegram_photos(indices=${JSON.stringify(action.indices)}, files=${action.files?.length ?? 0})`;
        case 'skip_photo':
            return 'skip_photo()';
        default:
            return safeJsonStringify(action);
    }
}

/** TEMP: comprehensive error dump for production debugging under the retry button. */
function formatRequestErrorDebug(err: unknown, retryAction: OnboardingRetryAction | null): string {
    const store = useOnboardingStore.getState();
    const status = store.status;
    const lines: string[] = [
        `time: ${new Date().toISOString()}`,
        `retry_action: ${describeRetryAction(retryAction)}`,
        `retryable: ${isRetryableRequestError(err)}`,
    ];

    if (err instanceof ApiError) {
        lines.push('error_type: ApiError');
        lines.push(`http_status: ${err.status}`);
        lines.push(`message: ${err.message}`);
        if (err.data !== undefined) {
            lines.push(`response_data:\n${safeJsonStringify(err.data)}`);
        }
    } else if (err instanceof Error) {
        lines.push(`error_type: ${err.name}`);
        lines.push(`message: ${err.message}`);
        if (err.stack) {
            lines.push(`stack:\n${err.stack}`);
        }
        const cause = (err as Error & { cause?: unknown }).cause;
        if (cause !== undefined) {
            lines.push(`cause:\n${cause instanceof Error ? cause.stack ?? cause.message : safeJsonStringify(cause)}`);
        }
    } else {
        lines.push(`error_type: ${typeof err}`);
        lines.push(`value:\n${safeJsonStringify(err)}`);
    }

    if (status) {
        lines.push('--- onboarding status snapshot ---');
        lines.push(`conversation_phase: ${status.conversation_phase ?? 'null'}`);
        lines.push(`onboarding_completed: ${status.onboarding_completed}`);
        lines.push(`missing_requirements: ${(status.missing_requirements ?? []).join(', ') || 'none'}`);
        lines.push(`quick_replies_count: ${status.quick_replies?.length ?? 0}`);
        if ((status.quick_replies?.length ?? 0) > 0) {
            lines.push(`quick_replies: ${safeJsonStringify(status.quick_replies)}`);
        }
        lines.push(`awaiting_location_confirmation: ${status.awaiting_location_confirmation ?? false}`);
        lines.push(`pending_location: ${safeJsonStringify(status.pending_location ?? null)}`);
        lines.push(`messages_count: ${status.messages?.length ?? 0}`);
        lines.push(`core_start_message_count: ${store.coreStartMessageCount}`);
        if ((status.messages?.length ?? 0) > 0) {
            const last = status.messages![status.messages!.length - 1];
            lines.push(`last_message: ${safeJsonStringify(last)}`);
        }
    } else {
        lines.push('--- onboarding status snapshot ---');
        lines.push('status: null (not loaded yet)');
        lines.push(`core_start_message_count: ${store.coreStartMessageCount}`);
    }

    lines.push(`view: ${store.view}`);

    return lines.join('\n');
}

function clearRetryState(): void {
    const store = useOnboardingStore.getState();
    store.setRetryAction(null);
    store.setRetryErrorDebug(null);
}

function handleRequestFailure(
    err: unknown,
    retryAction: OnboardingRetryAction | null,
    fallbackMessage: string,
): void {
    const store = useOnboardingStore.getState();

    if (retryAction && isRetryableRequestError(err)) {
        store.setError('');
        store.setRetryAction(retryAction);
        if (isAppDebug()) {
            const debug = formatRequestErrorDebug(err, retryAction);
            console.error('[onboarding retry]', debug, err);
            store.setRetryErrorDebug(debug);
        }
        return;
    }

    clearRetryState();
    store.setError(err instanceof Error ? err.message : fallbackMessage);
}

export async function executeRetry(webApp: TelegramWebApp, telegramUserId?: string): Promise<void> {
    const store = useOnboardingStore.getState();
    const action = store.retryAction;
    if (!action) {
        return;
    }

    store.setRetryAction(null);

    switch (action.kind) {
        case 'send_text':
            await sendText(webApp, action.message);
            break;
        case 'send_own_tag_ids':
            await sendOwnTagIds(webApp, action.ownTagIds, action.echo);
            break;
        case 'send_looking_for':
            await sendLookingFor(webApp, action.lookingFor, action.echo);
            break;
        case 'submit_base_data':
            if (telegramUserId) {
                await submitBaseData(webApp, telegramUserId, action.displayName, action.gender, action.birthDate);
            }
            break;
        case 'match_feedback':
            await submitMatchFeedback(webApp, action.candidateId, action.liked, action.reason);
            break;
        case 'import_telegram_photo':
            await importTelegramPhoto(webApp);
            break;
        case 'import_telegram_photos':
            await importMixedOnboardingPhotos(webApp, action.indices, action.files ?? []);
            break;
        case 'skip_photo':
            await skipPhotoStep(webApp);
            break;
        default:
            break;
    }
}

/**
 * Returns true when Core's status signals that base data (display_name / gender /
 * birth_date) still needs to be collected. This can happen two ways:
 *   1. The platform IS configured to run base_data phases — `conversation_phase`
 *      will be `base_data_*` and Core will be waiting for text input.
 *   2. The platform skips base_data phases entirely but the fields are still
 *      listed in `missing_requirements` — we must collect them ourselves first.
 * In both cases we intercept and show the miniapp's own wizard UI.
 */
function needsBaseData(status: AiOnboardingStatus): boolean {
    const phase = status.conversation_phase ?? '';
    if (phase.startsWith('base_data')) {
        return true;
    }
    const missing = status.missing_requirements ?? [];
    return missing.some((r) => r === 'display_name' || r === 'gender' || r === 'birth_date');
}

/**
 * Applies a fresh status snapshot from Core (contract 2.16.2) and auto-completes
 * once all gates pass. Handles pending_replies sequencing and empty-turn recovery.
 */
async function applyStatusUpdate(
    incoming: AiOnboardingStatus,
    webApp: TelegramWebApp,
    telegramUserId?: string,
    options: { allowRecovery?: boolean; previousStatus?: AiOnboardingStatus | null } = {},
): Promise<void> {
    const store = useOnboardingStore.getState();
    const previousStatus = options.previousStatus ?? store.status;
    const merged = mergeOnboardingStatus(previousStatus, incoming);
    const userId = telegramUserId || getTelegramViewerId();

    syncTagRestartSessionFlag(merged);

    if (merged.onboarding_completed || merged.completed) {
        store.clearPendingReplyState();
        store.setStatus(merged);
        finishStatusView(merged, webApp, userId);
        return;
    }

    const pendingReplies = extractPendingAssistantReplies(merged);

    if (pendingReplies.length > 0) {
        store.clearPendingReplyState();
        store.setStatus(merged);
        store.setPendingReplyTail(pendingReplies);
        store.setPendingReplyQueue([...pendingReplies]);
        resetLocationConfirmDismissed(merged);
        finishStatusView(merged, webApp, userId);
        return;
    }

    store.clearPendingReplyState();
    store.setStatus(merged);
    resetLocationConfirmDismissed(merged);

    if (options.allowRecovery !== false && shouldRecoverEmptyTurn(previousStatus, merged)) {
        const recovered = await callOnboardingApi<AiOnboardingStatus>(webApp, '/status');
        if (recovered.session_id === merged.session_id) {
            await applyStatusUpdate(recovered, webApp, telegramUserId, {
                allowRecovery: false,
                previousStatus: merged,
            });
            return;
        }
    }

    finishStatusView(merged, webApp, userId);
}

function resetLocationConfirmDismissed(status: AiOnboardingStatus): void {
    if (status.awaiting_location_confirmation !== true && status.pending_location == null) {
        useOnboardingStore.getState().setLocationConfirmDismissed(false);
    }
}

function finishStatusView(
    merged: AiOnboardingStatus,
    webApp: TelegramWebApp,
    userId: string,
): void {
    const store = useOnboardingStore.getState();

    if (merged.onboarding_completed) {
        clearChatSessionActive(userId);
        store.setView('completed');
        return;
    }

    if (needsBaseData(merged) && merged.session_kind !== 'tag_restart') {
        store.setView('base_data');
        return;
    }

    markChatSessionActive(userId);
    store.setView('chat');

    if (isReadyToComplete(merged)) {
        completeOnboarding(webApp).catch(() => {});
    }
}

export async function fetchOnboardingStatus(webApp: TelegramWebApp): Promise<AiOnboardingStatus> {
    return callOnboardingApi<AiOnboardingStatus>(webApp, '/status');
}

export async function restartTagOnboarding(webApp: TelegramWebApp, telegramUserId?: string): Promise<void> {
    const status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/restart', { method: 'POST' });
    await applyStatusUpdate(status, webApp, telegramUserId);
}

/**
 * Privileged self-serve profile reset. Core abandons sessions and wipes profile
 * fields; the miniapp then shows the welcome splash so the member re-runs the
 * exact first-time path (شروع → BaseDataWizard → POST /start as `initial`).
 * Do not resume into chat/base_data from the reset response.
 */
export async function fullRestartOnboarding(webApp: TelegramWebApp, telegramUserId?: string): Promise<void> {
    await callOnboardingApi<AiOnboardingStatus>(webApp, '/full-restart', { method: 'POST' });

    const userId = telegramUserId || getTelegramViewerId();
    clearStartedFlag(userId);
    clearTagRestartSessionActive();
    clearProfileHandoff(userId);

    const store = useOnboardingStore.getState();
    store.setError('');
    store.setStatus(null);
    store.setCoreStartMessageCount(0);
    store.clearMatchFeedbackMessages();
    store.clearPendingReplyState();
    store.setLocationConfirmDismissed(false);
    store.setOptimisticUserMessage(null);
    store.setSending(false);
    store.setPhotoBusy(false);
    store.setPendingPhotoPreviewUrl(null);
    store.setTelegramPhotoStatus('unchecked');
    store.setTelegramPhotoPreviews([]);
    store.setLastPhotoFaceRejectCount(0);
    store.setRetryAction(null);
    store.setRetryErrorDebug(null);
    if (store.howItWorksOpen) {
        store.toggleHowItWorks();
    }
    store.setView('splash');
}

export async function resumeOnboardingSession(webApp: TelegramWebApp, telegramUserId: string): Promise<void> {
    useOnboardingStore.getState().setView('loading');
    const status = await fetchOnboardingStatus(webApp);

    if (status.status === 'InProgress' && status.session_id != null) {
        await applyStatusUpdate(status, webApp, telegramUserId);
        return;
    }

    if (!hasBaseDataCollected(telegramUserId)) {
        useOnboardingStore.getState().setView('base_data');
        return;
    }

    const started = await callOnboardingApi<AiOnboardingStatus>(webApp, '/start', { method: 'POST' });
    await applyStatusUpdate(started, webApp, telegramUserId);
}

export async function loadStatus(webApp: TelegramWebApp): Promise<void> {
    let status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/status');
    if (needsStart(status)) {
        status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/start', { method: 'POST' });
    }
    await applyStatusUpdate(status, webApp);
}

/**
 * Triggered by the splash screen's "Start" button.
 *
 * Flow: splash intro → base-data wizard → Core WS RPC profile + start.
 * Never POST /start here — that would skip the wizard when Core/local flags say base data exists.
 */
export function beginOnboarding(_webApp: TelegramWebApp, telegramUserId: string): void {
    const store = useOnboardingStore.getState();
    clearChatSessionActive(telegramUserId);
    store.setError('');
    store.setStatus(null);
    store.setCoreStartMessageCount(0);
    store.clearMatchFeedbackMessages();
    store.clearPendingReplyState();
    store.setLocationConfirmDismissed(false);
    store.setView('base_data');
}

export async function resumeOnboarding(webApp: TelegramWebApp, telegramUserId: string): Promise<void> {
    return resumeOnboardingSession(webApp, telegramUserId);
}

/** Clears the local started flag so the welcome splash shows again on next load. */
export function clearStartedFlag(telegramUserId: string): void {
    localStorage.removeItem(startedFlagKey(telegramUserId));
    localStorage.removeItem(baseDataFlagKey(telegramUserId));
    clearChatSessionActive(telegramUserId);
}

/**
 * Submits the three base-data fields via Core WS RPC (contract 5.0.0):
 *   1. PUT /profile — display_name, gender, birth_date
 *   2. POST /ai-onboarding/start (or resume)
 *   3. Auto-fill remaining base_data phases via POST /ai-onboarding/messages
 */
export async function submitBaseData(
    webApp: TelegramWebApp,
    telegramUserId: string,
    displayName: string,
    gender: string,
    birthDate: string,
): Promise<void> {
    const store = useOnboardingStore.getState();
    store.setError('');
    clearRetryState();

    const nameResult = validateDisplayName(displayName);
    if (!nameResult.ok) {
        store.setError(nameResult.message);
        store.setView('base_data');
        return;
    }

    try {
        await apiPut<Record<string, unknown>>(
            '/profile',
            {
                display_name: nameResult.value,
                gender,
                birth_date: birthDate,
            },
            CORE_API,
        );

        let status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/start', {
            method: 'POST',
            body: JSON.stringify({ locale: resolveLocale(webApp) }),
        });

        for (let attempt = 0; attempt < 5; attempt += 1) {
            const phase = String(status.conversation_phase ?? '');
            if (!phase.startsWith('base_data')) {
                break;
            }
            const message = phase === 'base_data_display_name'
                ? nameResult.value
                : phase === 'base_data_gender'
                    ? gender
                    : phase === 'base_data_birth_date'
                        ? birthDate
                        : null;
            if (message === null) {
                break;
            }
            status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/messages', {
                method: 'POST',
                body: JSON.stringify({ message, locale: resolveLocale(webApp) }),
            });
        }

        markBaseDataCollected(telegramUserId);

        const coreSkip = Math.max(0, (status.messages?.length ?? 0) - 1);
        store.setCoreStartMessageCount(coreSkip);

        await applyStatusUpdate(status, webApp, telegramUserId);
        markStarted(telegramUserId);
    } catch (err) {
        handleRequestFailure(err, {
            kind: 'submit_base_data',
            displayName,
            gender,
            birthDate,
        }, 'خطا در ذخیره اطلاعات پایه.');
        store.setView('base_data');
    }
}

export async function refreshStatusSilently(webApp: TelegramWebApp): Promise<void> {
    const status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/status');
    await applyStatusUpdate(status, webApp);
}

export async function sendText(webApp: TelegramWebApp, message: string): Promise<void> {
    const trimmed = message.trim();
    if (!trimmed) {
        return;
    }

    const store = useOnboardingStore.getState();
    // Hard lock against double-submit (ok button race before `sending` paints).
    if (store.sending) {
        return;
    }

    // Client-validate display_name before posting (length + letters-only).
    if (store.status?.conversation_phase === 'base_data_display_name') {
        const result = validateDisplayName(trimmed);
        if (!result.ok) {
            store.setOptimisticUserMessage(trimmed);
            store.setClientAssistantNotice(result.message);
            return;
        }
    }
    store.setClientAssistantNotice(null);

    // Echo the user's message into the chat immediately (optimistic) so it stays
    // visible while Core is thinking; the system side shows the typing dots.
    // Cleared in `finally` once the authoritative transcript replaces it.
    store.setOptimisticUserMessage(trimmed);
    store.setSending(true);
    store.setError('');
    clearRetryState();

    try {
        const status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/messages', {
            method: 'POST',
            body: JSON.stringify({ message: trimmed }),
        });
        await applyStatusUpdate(status, webApp);
    } catch (err) {
        handleRequestFailure(err, { kind: 'send_text', message: trimmed }, 'ارسال پیام ناموفق بود.');
    } finally {
        store.setSending(false);
        store.setOptimisticUserMessage(null);
    }
}

/**
 * Contract 5.29.0 — submit Self Appearance chip picks as `own_tag_ids`.
 * Free text is not allowed in this phase; Core advances group-by-group.
 */
export async function sendOwnTagIds(
    webApp: TelegramWebApp,
    ownTagIds: number[],
    echoLabel?: string,
): Promise<void> {
    const ids = ownTagIds
        .map((id) => Number(id))
        .filter((id) => Number.isFinite(id) && id > 0);

    if (ids.length === 0) {
        return;
    }

    const store = useOnboardingStore.getState();
    if (store.sending) {
        return;
    }

    const selection = store.status?.appearance_selection ?? null;
    const echo = echoLabel?.trim()
        || (selection ? assembleAppearanceEcho(selection, ids) : '')
        || ids.join('، ');

    store.setOptimisticUserMessage(echo);
    store.setSending(true);
    store.setError('');
    clearRetryState();

    try {
        const status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/messages', {
            method: 'POST',
            body: JSON.stringify({ own_tag_ids: ids }),
        });
        await applyStatusUpdate(status, webApp);
    } catch (err) {
        handleRequestFailure(
            err,
            { kind: 'send_own_tag_ids', ownTagIds: ids, echo },
            'ثبت انتخاب ناموفق بود.',
        );
    } finally {
        store.setSending(false);
        store.setOptimisticUserMessage(null);
    }
}

/**
 * Contract 7.1.0 — submit looking-for chip pick as `looking_for`.
 * Free text is not allowed in this phase.
 */
export async function sendLookingFor(
    webApp: TelegramWebApp,
    lookingFor: string,
    echoLabel?: string,
): Promise<void> {
    const value = lookingFor.trim();
    if (!value) {
        return;
    }

    const store = useOnboardingStore.getState();
    if (store.sending) {
        return;
    }

    const options = store.status?.looking_for_options ?? null;
    const echo = echoLabel?.trim()
        || (options ? assembleLookingForEcho(options, value) : '')
        || value;

    store.setOptimisticUserMessage(echo);
    store.setSending(true);
    store.setError('');
    clearRetryState();

    try {
        const status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/messages', {
            method: 'POST',
            body: JSON.stringify({ looking_for: value }),
        });
        await applyStatusUpdate(status, webApp);
    } catch (err) {
        handleRequestFailure(
            err,
            { kind: 'send_looking_for', lookingFor: value, echo },
            'ثبت انتخاب ناموفق بود.',
        );
    } finally {
        store.setSending(false);
        store.setOptimisticUserMessage(null);
    }
}

export function selectQuickReply(webApp: TelegramWebApp, value: string): Promise<void> {
    const store = useOnboardingStore.getState();
    const phase = store.status?.conversation_phase ?? '';

    // ok/باشه is only for hardcoded ack steps. If phase already moved to tags
    // (stale button / double-tap), do not POST — Core would mark the tag answered.
    if (
        value.toLowerCase() === 'ok'
        && (phase.startsWith('self_tags_') || phase.startsWith('desired_tags_'))
    ) {
        return Promise.resolve();
    }

    if (store.status?.awaiting_location_confirmation === true) {
        store.setLocationConfirmDismissed(true);
    }
    // Send the Farsi display label so the chat bubble matches the button text.
    // Core accepts بله/آره/درسته/خیر as yes/no and باشه as the ok-ack for hardcoded steps.
    return sendText(webApp, quickReplyLabel(value));
}

export async function uploadPhotoFile(webApp: TelegramWebApp, file: File): Promise<void> {
    const store = useOnboardingStore.getState();
    store.setPhotoBusy(true);
    store.setError('');
    clearRetryState();

    const previewUrl = URL.createObjectURL(file);
    store.setPendingPhotoPreviewUrl(previewUrl);

    try {
        const form = new FormData();
        form.append('photo', file, file.name || 'photo.jpg');
        form.append('is_primary', '1');

        const response = await apiUploadForm<AiOnboardingPhotoMutationResponse>(
            '/photos',
            form,
            { 'Accept-Language': resolveLocale(webApp) },
            AI_ONBOARDING_API,
        );
        await applyStatusUpdate(response.status, webApp);
    } catch (err) {
        handleRequestFailure(err, null, 'آپلود تصویر ناموفق بود.');
    } finally {
        URL.revokeObjectURL(previewUrl);
        store.setPendingPhotoPreviewUrl(null);
        store.setPhotoBusy(false);
    }
}

export async function importTelegramPhoto(webApp: TelegramWebApp): Promise<void> {
    const store = useOnboardingStore.getState();
    store.setPhotoBusy(true);
    store.setError('');
    clearRetryState();

    try {
        const response = await callOnboardingApi<AiOnboardingTelegramImportResponse>(
            webApp,
            '/photos/telegram-import',
            { method: 'POST' },
        );

        if (response.status) {
            await applyStatusUpdate(response.status, webApp);
        }

        if (!response.imported) {
            store.setError('عکس پروفایل تلگرام پیدا نشد. می‌توانید از گالری آپلود کنید.');
        }
    } catch (err) {
        handleRequestFailure(err, { kind: 'import_telegram_photo' }, 'دریافت عکس تلگرام ناموفق بود.');
    } finally {
        store.setPhotoBusy(false);
    }
}

export async function completeOnboarding(webApp: TelegramWebApp): Promise<void> {
    const store = useOnboardingStore.getState();
    if (store.view === 'completed') {
        return;
    }

    try {
        const status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/complete', { method: 'POST' });
        await applyStatusUpdate(status, webApp);
    } catch {
        // Gates not actually met yet (e.g. a requirement appeared after this was
        // queued) — just let the normal chat flow continue; isReadyToComplete()
        // will retry next time a status refresh says it's actually ready.
    }
}

export async function submitMatchFeedback(
    webApp: TelegramWebApp,
    candidateId: number,
    liked: boolean,
    reason?: string,
): Promise<void> {
    const store = useOnboardingStore.getState();
    const trimmedReason = reason?.trim() ?? '';
    // Core does not echo like/dislike feedback into the transcript, so we keep the
    // member's own reply visible in the chat ourselves. Persist it (not a transient
    // optimistic bubble) so it stays put while the next candidate loads.
    store.addMatchFeedbackMessage(
        liked ? 'آره' : (trimmedReason || 'رد'),
    );
    store.setSending(true);
    store.setError('');
    clearRetryState();

    const body: { candidate_id: number; liked: boolean; reason?: string } = {
        candidate_id: candidateId,
        liked,
    };
    // Contract 2.17.1: reason is optional — omit when empty.
    if (trimmedReason) {
        body.reason = trimmedReason;
    }

    try {
        const status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/match-feedback', {
            method: 'POST',
            body: JSON.stringify(body),
        });
        await applyStatusUpdate(status, webApp);
    } catch (err) {
        handleRequestFailure(err, {
            kind: 'match_feedback',
            candidateId,
            liked,
            reason: trimmedReason,
        }, 'ثبت نظر ناموفق بود.');
    } finally {
        store.setSending(false);
    }
}

export async function checkTelegramPhoto(webApp: TelegramWebApp): Promise<void> {
    const store = useOnboardingStore.getState();
    store.setTelegramPhotoStatus('checking');
    store.setLastPhotoFaceRejectCount(0);

    try {
        const result = await callOnboardingApi<AiOnboardingTelegramCheckResponse>(
            webApp,
            '/photos/telegram-check',
        );
        const previews = result.available ? result.photos ?? [] : [];
        store.setTelegramPhotoPreviews(previews);
        store.setTelegramPhotoStatus(previews.length > 0 ? 'available' : 'unavailable');
    } catch {
        store.setTelegramPhotoPreviews([]);
        store.setTelegramPhotoStatus('unavailable');
    }
}

/**
 * Imports selected Telegram profile photos and/or gallery uploads from the
 * onboarding picker in one batch (capped by Core's `max_photos`).
 *
 * Contract 7.3.0: Platform does not preflight-block no-face photos. Core
 * soft-accepts every file, auto-primaries the first face, and usually returns
 * an empty `rejected[]`. ≥1 photo is required; face is not.
 */
export async function importMixedOnboardingPhotos(
    webApp: TelegramWebApp,
    indices: number[],
    files: File[],
): Promise<OnboardingPhotoImportResult | null> {
    if (indices.length === 0 && files.length === 0) {
        return null;
    }

    const store = useOnboardingStore.getState();
    const maxPhotos = resolveMaxProfilePhotos(store.status?.max_photos);
    const existingCount = store.status?.photos?.length ?? 0;

    if (existingCount + indices.length + files.length > maxPhotos) {
        store.setError(`شما میتوانید حداکثر ${maxPhotos.toLocaleString('fa-IR')} تصویر ارسال کنید`);
        return null;
    }

    // Match Platform BFF order: ascending TG indices, then gallery files.
    const sortedIndices = [...indices].sort((a, b) => a - b);

    store.setPhotoBusy(true);
    store.setError('');
    store.setLastPhotoFaceRejectCount(0);
    clearRetryState();

    const retryAction = { kind: 'import_telegram_photos' as const, indices: sortedIndices, files };

    try {
        let response: AiOnboardingTelegramImportResponse;

        if (files.length === 0) {
            response = await callOnboardingApi<AiOnboardingTelegramImportResponse>(
                webApp,
                '/photos/telegram-import',
                {
                    method: 'POST',
                    body: JSON.stringify({ indices: sortedIndices }),
                },
            );
        } else {
            const form = new FormData();
            sortedIndices.forEach((index) => {
                form.append('indices[]', String(index));
            });
            files.forEach((file) => {
                form.append('photos[]', file, file.name || 'photo.jpg');
            });
            form.append('is_primary', '1');

            response = await apiUploadForm<AiOnboardingTelegramImportResponse>(
                '/photos/telegram-import',
                form,
                { 'Accept-Language': resolveLocale(webApp) },
                AI_ONBOARDING_PLATFORM_API,
            );
        }

        const rejected = Array.isArray(response.rejected) ? response.rejected : [];
        const rejectedTelegramIndices: number[] = [];
        const rejectedLocalIndexes: number[] = [];
        const tgCount = sortedIndices.length;

        for (const row of rejected) {
            const batchIndex = row.index;
            if (typeof batchIndex !== 'number' || batchIndex < 0) {
                continue;
            }
            if (batchIndex < tgCount) {
                rejectedTelegramIndices.push(sortedIndices[batchIndex]!);
            } else {
                rejectedLocalIndexes.push(batchIndex - tgCount);
            }
        }

        const hadRejections = rejected.length > 0;

        if (rejectedTelegramIndices.length > 0) {
            store.removeTelegramPhotoPreviewsByIndices(rejectedTelegramIndices);
            const remaining = useOnboardingStore.getState().telegramPhotoPreviews;
            if (remaining.length === 0) {
                store.setTelegramPhotoStatus('unavailable');
            }
        }

        store.setLastPhotoFaceRejectCount(0);

        if (!response.imported) {
            store.setError('عکس‌های انتخاب‌شده وارد نشد. می‌توانید از گالری آپلود کنید.');
            return null;
        }

        if (response.status) {
            await applyStatusUpdate(response.status, webApp);
        }

        const acceptedFromResponse = Array.isArray(response.photos)
            ? response.photos.length
            : (response.photo ? 1 : 0);
        const importedAnything = acceptedFromResponse > 0 || Boolean(response.imported);

        if (hadRejections && !importedAnything) {
            store.setError('آپلود عکس ناموفق بود. لطفاً دوباره تلاش کنید.');
        } else if (hadRejections) {
            const n = rejected.length.toLocaleString('fa-IR');
            store.setError(`${n} عکس ذخیره نشد؛ بقیه ذخیره شدند.`);
        }

        return {
            submittedTelegramIndices: sortedIndices,
            rejectedTelegramIndices,
            rejectedLocalIndexes,
            hadRejections,
            importedAnything,
            keepAcceptedInPicker: false,
        };
    } catch (err) {
        handleRequestFailure(err, retryAction, 'دریافت عکس‌های تلگرام ناموفق بود.');
        return null;
    } finally {
        store.setPhotoBusy(false);
    }
}

/**
 * @deprecated Use importMixedOnboardingPhotos — kept as a thin alias for callers that only pass indices.
 */
export async function importTelegramPhotos(
    webApp: TelegramWebApp,
    indices: number[],
): Promise<OnboardingPhotoImportResult | null> {
    return importMixedOnboardingPhotos(webApp, indices, []);
}

export async function skipPhotoStep(webApp: TelegramWebApp): Promise<void> {
    const store = useOnboardingStore.getState();
    store.setPhotoBusy(true);
    store.setError('');
    clearRetryState();

    try {
        const status = await callOnboardingApi<AiOnboardingStatus>(webApp, '/photos/skip', { method: 'POST' });
        await applyStatusUpdate(status, webApp);
    } catch (err) {
        handleRequestFailure(err, { kind: 'skip_photo' }, 'رد کردن عکس ناموفق بود.');
    } finally {
        store.setPhotoBusy(false);
    }
}

let profileHandoffPrefetch: Promise<void> | null = null;

/**
 * Prefetch own profile before the hard redirect to stranger-chat so bootstrap
 * can hydrate cachedProfile instantly from sessionStorage.
 */
export function prefetchProfileHandoff(): Promise<void> {
    if (profileHandoffPrefetch) {
        return profileHandoffPrefetch;
    }

    profileHandoffPrefetch = (async () => {
        const status = useOnboardingStore.getState().status;
        if (!status) {
            return;
        }

        const viewerId = getTelegramViewerId();
        if (!viewerId) {
            return;
        }

        try {
            const [me, profileRaw] = await Promise.all([
                apiGet<Record<string, unknown>>('/account/me').catch(() => null),
                apiGet<Record<string, unknown>>('/profile').catch(() => null),
            ]);

            const profileSource = profileRaw && Object.keys(profileRaw).length > 0
                ? profileRaw
                : (me ?? {});
            const fromApi = mapCoreProfile(profileSource);
            const fromOnboarding = mapOnboardingStatusToProfile(status, me);
            const profile = mergeUserProfiles(fromOnboarding, fromApi) ?? fromApi;

            if (profile.user_id) {
                saveProfileHandoff(viewerId, profile);
            }
        } catch {
            const fallback = mapOnboardingStatusToProfile(status);
            if (fallback.user_id) {
                saveProfileHandoff(viewerId, fallback);
            }
        }
    })();

    return profileHandoffPrefetch;
}
