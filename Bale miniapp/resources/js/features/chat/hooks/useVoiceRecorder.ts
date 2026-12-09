import { useCallback, useEffect, useRef, useState } from 'react';

export interface VoiceRecorderState {
    isRecording: boolean;
    seconds: number;
    /** Smoothed mic loudness in 0..1 while recording. */
    level: number;
    /** Resolves true when the MediaRecorder is running. */
    start: () => Promise<boolean>;
    stop: () => Promise<File | null>;
    cancel: () => void;
    error: string | null;
}

const MAX_SECONDS = 120;
const LEVEL_ATTACK = 0.35;
const LEVEL_RELEASE = 0.08;
/** Scale RMS so typical speech reaches ~0.6–1.0 */
const LEVEL_GAIN = 5.85;

/**
 * Session-wide mic stream: survives Composer remounts (chat switches) so Telegram
 * WebView does not re-prompt. Released only on hard failure or full page unload.
 */
let sharedMicStream: MediaStream | null = null;
let sharedMicAcquire: Promise<MediaStream> | null = null;

function streamIsLive(stream: MediaStream | null): stream is MediaStream {
    return Boolean(stream && stream.active && stream.getTracks().some((t) => t.readyState === 'live'));
}

function releaseSharedMicStream(): void {
    sharedMicStream?.getTracks().forEach((t) => t.stop());
    sharedMicStream = null;
    sharedMicAcquire = null;
}

async function acquireSharedMicStream(): Promise<MediaStream> {
    if (streamIsLive(sharedMicStream)) {
        return sharedMicStream;
    }
    releaseSharedMicStream();
    if (!sharedMicAcquire) {
        sharedMicAcquire = navigator.mediaDevices
            .getUserMedia({ audio: true })
            .then((stream) => {
                sharedMicStream = stream;
                sharedMicAcquire = null;
                return stream;
            })
            .catch((err) => {
                sharedMicAcquire = null;
                throw err;
            });
    }
    return sharedMicAcquire;
}

if (typeof window !== 'undefined') {
    window.addEventListener('pagehide', () => releaseSharedMicStream());
}

function pickMime(): string {
    const candidates = ['audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/webm', 'audio/mp4'];
    for (const type of candidates) {
        if (typeof MediaRecorder !== 'undefined' && MediaRecorder.isTypeSupported(type)) {
            return type;
        }
    }
    return '';
}

export function useVoiceRecorder(): VoiceRecorderState {
    const [isRecording, setIsRecording] = useState(false);
    const [seconds, setSeconds] = useState(0);
    const [level, setLevel] = useState(0);
    const [error, setError] = useState<string | null>(null);

    const recorderRef = useRef<MediaRecorder | null>(null);
    const chunksRef = useRef<BlobPart[]>([]);
    const timerRef = useRef<ReturnType<typeof setInterval> | null>(null);
    const mimeRef = useRef<string>('');
    const audioCtxRef = useRef<AudioContext | null>(null);
    const analyserRef = useRef<AnalyserNode | null>(null);
    const rafRef = useRef<number | null>(null);
    const levelSmoothRef = useRef(0);
    const timeDomainRef = useRef<Uint8Array | null>(null);

    const stopMeter = useCallback(() => {
        if (rafRef.current != null) {
            cancelAnimationFrame(rafRef.current);
            rafRef.current = null;
        }
        analyserRef.current = null;
        timeDomainRef.current = null;
        if (audioCtxRef.current) {
            void audioCtxRef.current.close().catch(() => undefined);
            audioCtxRef.current = null;
        }
        levelSmoothRef.current = 0;
        setLevel(0);
    }, []);

    /** End the current take — keep the shared mic stream for the Mini App session. */
    const endTake = useCallback(() => {
        if (timerRef.current) {
            clearInterval(timerRef.current);
            timerRef.current = null;
        }
        stopMeter();
        recorderRef.current = null;
        chunksRef.current = [];
        setIsRecording(false);
        setSeconds(0);
    }, [stopMeter]);

    // Leaving a chat must not kill the session mic; only abort an in-flight take.
    useEffect(
        () => () => {
            const recorder = recorderRef.current;
            if (recorder && recorder.state !== 'inactive') {
                try {
                    chunksRef.current = [];
                    recorder.ondataavailable = null;
                    recorder.onstop = null;
                    recorder.stop();
                } catch {
                    // Ignore — unmount teardown.
                }
            }
            endTake();
        },
        [endTake],
    );

    const startMeter = useCallback((stream: MediaStream) => {
        try {
            const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
            const ctx = new AudioCtx();
            const source = ctx.createMediaStreamSource(stream);
            const analyser = ctx.createAnalyser();
            analyser.fftSize = 256;
            analyser.smoothingTimeConstant = 0.5;
            source.connect(analyser);
            // Analysis only — do not connect to destination.

            audioCtxRef.current = ctx;
            analyserRef.current = analyser;
            timeDomainRef.current = new Uint8Array(analyser.fftSize);
            levelSmoothRef.current = 0;

            const tick = () => {
                const a = analyserRef.current;
                const buf = timeDomainRef.current;
                if (!a || !buf) {
                    return;
                }
                a.getByteTimeDomainData(buf);
                let sum = 0;
                for (let i = 0; i < buf.length; i++) {
                    const v = (buf[i]! - 128) / 128;
                    sum += v * v;
                }
                const rms = Math.sqrt(sum / buf.length);
                const instant = Math.min(1, rms * LEVEL_GAIN);
                const prev = levelSmoothRef.current;
                const coeff = instant > prev ? LEVEL_ATTACK : LEVEL_RELEASE;
                const next = prev + (instant - prev) * coeff;
                levelSmoothRef.current = next;
                setLevel(next);
                rafRef.current = requestAnimationFrame(tick);
            };
            rafRef.current = requestAnimationFrame(tick);
        } catch {
            // Metering is non-critical; recording still works without it.
        }
    }, []);

    const start = useCallback(async (): Promise<boolean> => {
        setError(null);
        try {
            const stream = await acquireSharedMicStream();
            const mime = pickMime();
            mimeRef.current = mime;
            const recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
            chunksRef.current = [];
            recorder.ondataavailable = (e) => {
                if (e.data.size > 0) {
                    chunksRef.current.push(e.data);
                }
            };
            recorder.start();
            recorderRef.current = recorder;
            startMeter(stream);
            setIsRecording(true);
            setSeconds(0);
            timerRef.current = setInterval(() => {
                setSeconds((prev) => {
                    if (prev + 1 >= MAX_SECONDS) {
                        recorderRef.current?.stop();
                    }
                    return prev + 1;
                });
            }, 1000);
            return true;
        } catch {
            setError('دسترسی به میکروفون امکان‌پذیر نیست.');
            endTake();
            releaseSharedMicStream();
            return false;
        }
    }, [endTake, startMeter]);

    const stop = useCallback(async (): Promise<File | null> => {
        const recorder = recorderRef.current;
        if (!recorder) {
            endTake();
            return null;
        }
        return new Promise<File | null>((resolve) => {
            recorder.onstop = () => {
                const type = mimeRef.current || 'audio/webm';
                const ext = type.includes('ogg') ? 'ogg' : type.includes('mp4') ? 'm4a' : 'webm';
                const blob = new Blob(chunksRef.current, { type });
                endTake();
                if (blob.size === 0) {
                    resolve(null);
                    return;
                }
                resolve(new File([blob], `voice-${Date.now()}.${ext}`, { type }));
            };
            recorder.stop();
        });
    }, [endTake]);

    const cancel = useCallback(() => {
        const recorder = recorderRef.current;
        if (recorder && recorder.state !== 'inactive') {
            try {
                // Drop the take — onstop still fires, but we wipe chunks first.
                chunksRef.current = [];
                recorder.ondataavailable = null;
                recorder.onstop = () => endTake();
                recorder.stop();
                return;
            } catch {
                // Fall through to hard cleanup of the take only.
            }
        }
        endTake();
    }, [endTake]);

    return { isRecording, seconds, level, start, stop, cancel, error };
}
