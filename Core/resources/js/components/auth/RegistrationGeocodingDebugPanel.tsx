import { useState } from 'react';
import type { AiOnboardingStatus } from '@/types/api';
import { cn } from '@/lib/utils';

interface RegistrationGeocodingDebugPanelProps {
    entries: NonNullable<AiOnboardingStatus['geocoding_debug']>;
}

/** Local/staging-only panel — API already omits geocoding_debug in production. */
export function RegistrationGeocodingDebugPanel({ entries }: RegistrationGeocodingDebugPanelProps) {
    const [open, setOpen] = useState(true);

    return (
        <div className="z-10 shrink-0 px-3 pb-2">
            <div className="rounded-xl border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs text-foreground">
                <button
                    type="button"
                    onClick={() => setOpen((v) => !v)}
                    className="flex w-full items-center justify-between gap-2 font-semibold text-amber-800 dark:text-amber-200"
                >
                    <span>geocoding_debug ({entries.length})</span>
                    <span className="font-normal opacity-70">{open ? 'مخفی' : 'نمایش'}</span>
                </button>
                {open && (
                    <pre
                        className={cn(
                            'mt-2 max-h-56 overflow-auto rounded-lg bg-black/80 p-2',
                            'font-mono text-[10px] leading-snug text-emerald-300 whitespace-pre-wrap break-all',
                        )}
                    >
                        {JSON.stringify(entries, null, 2)}
                    </pre>
                )}
            </div>
        </div>
    );
}
