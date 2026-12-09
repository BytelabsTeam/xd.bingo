import { useCallback, useRef, useState } from 'react';

export type VoiceRecorderState = 'idle' | 'recording' | 'cancelled';

const MIN_DURATION_MS = 1000;

function normalizeAudioMimeType(mimeType: string): string {
    const base = mimeType.split(';')[0]?.trim().toLowerCase() ?? 'audio/webm';

    if (base.startsWith('audio/')) {
        return base;
    }

    if (base === 'video/webm') {
        return 'audio/webm';
    }

    return 'audio/webm';
}

function pickMimeType(): string | undefined {
    if (typeof MediaRecorder === 'undefined') {
        return undefined;
    }

    const candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'];
    return candidates.find((type) => MediaRecorder.isTypeSupported(type));
}

export function useVoiceRecorder() {
    const [state, setState] = useState<VoiceRecorderState>('idle');
    const [durationMs, setDurationMs] = useState(0);
    const mediaRecorderRef = useRef<MediaRecorder | null>(null);
    const chunksRef = useRef<Blob[]>([]);
    const streamRef = useRef<MediaStream | null>(null);
    const startedAtRef = useRef(0);
    const timerRef = useRef<number | null>(null);

    const cleanupStream = useCallback(() => {
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
    }, []);

    const stopTimer = useCallback(() => {
        if (timerRef.current != null) {
            window.clearInterval(timerRef.current);
            timerRef.current = null;
        }
    }, []);

    const startRecording = useCallback(async (): Promise<boolean> => {
        if (state === 'recording') {
            return true;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const mimeType = pickMimeType();
            const recorder = mimeType
                ? new MediaRecorder(stream, { mimeType })
                : new MediaRecorder(stream);

            chunksRef.current = [];
            streamRef.current = stream;
            mediaRecorderRef.current = recorder;
            startedAtRef.current = Date.now();
            setDurationMs(0);
            setState('recording');

            recorder.ondataavailable = (event) => {
                if (event.data.size > 0) {
                    chunksRef.current.push(event.data);
                }
            };

            recorder.start(250);
            timerRef.current = window.setInterval(() => {
                setDurationMs(Date.now() - startedAtRef.current);
            }, 200);

            return true;
        } catch {
            setState('idle');
            return false;
        }
    }, [state]);

    const cancelRecording = useCallback(() => {
        const recorder = mediaRecorderRef.current;
        if (recorder && recorder.state !== 'inactive') {
            recorder.stop();
        }
        stopTimer();
        cleanupStream();
        mediaRecorderRef.current = null;
        chunksRef.current = [];
        setDurationMs(0);
        setState('cancelled');
        window.setTimeout(() => setState('idle'), 0);
    }, [cleanupStream, stopTimer]);

    const finishRecording = useCallback(async (): Promise<File | null> => {
        const recorder = mediaRecorderRef.current;
        if (!recorder || state !== 'recording') {
            return null;
        }

        const elapsed = Date.now() - startedAtRef.current;
        if (elapsed < MIN_DURATION_MS) {
            cancelRecording();
            return null;
        }

        return new Promise((resolve) => {
            recorder.onstop = () => {
                stopTimer();
                cleanupStream();

                const mimeType = normalizeAudioMimeType(recorder.mimeType || 'audio/webm');
                const blob = new Blob(chunksRef.current, { type: mimeType });
                const extension = mimeType.includes('ogg')
                    ? 'ogg'
                    : mimeType.includes('mp4') || mimeType.includes('mpeg')
                      ? 'm4a'
                      : 'webm';
                const file = new File([blob], `voice-${Date.now()}.${extension}`, { type: mimeType });

                mediaRecorderRef.current = null;
                chunksRef.current = [];
                setDurationMs(0);
                setState('idle');
                resolve(file);
            };

            if (recorder.state !== 'inactive') {
                recorder.stop();
            } else {
                resolve(null);
            }
        });
    }, [cancelRecording, cleanupStream, state, stopTimer]);

    return {
        state,
        durationMs,
        startRecording,
        cancelRecording,
        finishRecording,
    };
}
