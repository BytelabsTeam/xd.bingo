interface ReportOfficerAvatarProps {
    /** Speeds up the write cycle while the report is being submitted. */
    sending?: boolean;
}

/**
 * Looping report mascot: nods in acknowledgement, writes the report down,
 * grins wider, then eases back to the opening pose so the cycle repeats
 * seamlessly. Motion lives in `.report-officer-*` keyframes (stranger-miniapp.css);
 * every static attribute below matches the 0% frame.
 */
export function ReportOfficerAvatar({ sending = false }: ReportOfficerAvatarProps) {
    return (
        <svg
            className={`report-officer${sending ? ' report-officer--sending' : ''}`}
            viewBox="0 0 140 128"
            width="132"
            height="120"
            aria-hidden="true"
        >
            <defs>
                <linearGradient id="report-officer-badge" x1="0%" y1="0%" x2="100%" y2="100%">
                    <stop offset="0%" stopColor="#5ad0ff" />
                    <stop offset="55%" stopColor="#3b82f6" />
                    <stop offset="100%" stopColor="#c084fc" />
                </linearGradient>
                <radialGradient id="report-officer-glow" cx="50%" cy="50%" r="50%">
                    <stop offset="0%" stopColor="#3b82f6" stopOpacity="0.35" />
                    <stop offset="100%" stopColor="#3b82f6" stopOpacity="0" />
                </radialGradient>
            </defs>

            <ellipse cx="70" cy="112" rx="54" ry="16" fill="url(#report-officer-glow)" />

            <g className="report-officer-body">
                <path
                    d="M70 64c-20 0-32 12-35 32l-2 22c0 4 2 6 6 6h62c4 0 6-2 6-6l-2-22c-3-20-15-32-35-32z"
                    fill="#22345f"
                />
                <path d="M70 76v46" stroke="#16264a" strokeWidth="2.5" strokeLinecap="round" />
                <path d="M58 65l12 12-9 5-6-14z" fill="#2c4577" />
                <path d="M82 65L70 77l9 5 6-14z" fill="#2c4577" />
                <rect x="34" y="80" width="14" height="7" rx="3.5" fill="url(#report-officer-badge)" opacity="0.75" />
                <rect x="92" y="80" width="14" height="7" rx="3.5" fill="url(#report-officer-badge)" opacity="0.75" />
            </g>

            <rect x="62" y="56" width="16" height="14" rx="6" fill="#eeb287" />

            <g className="report-officer-head">
                <circle cx="41" cy="46" r="6" fill="#ffd9b8" />
                <circle cx="99" cy="46" r="6" fill="#ffd9b8" />
                <ellipse cx="70" cy="44" rx="28" ry="26" fill="#ffd9b8" />

                <g className="report-officer-blush">
                    <ellipse cx="49" cy="55" rx="7.5" ry="4.5" fill="#ff8fa3" />
                    <ellipse cx="91" cy="55" rx="7.5" ry="4.5" fill="#ff8fa3" />
                </g>

                <g className="report-officer-eyes">
                    <path
                        d="M50 48q8-11 16 0"
                        fill="none"
                        stroke="#2b2118"
                        strokeWidth="4"
                        strokeLinecap="round"
                    />
                    <path
                        d="M74 48q8-11 16 0"
                        fill="none"
                        stroke="#2b2118"
                        strokeWidth="4"
                        strokeLinecap="round"
                    />
                </g>

                <path
                    className="report-officer-mouth report-officer-mouth--soft"
                    d="M63 58q7 7 14 0"
                    fill="none"
                    stroke="#2b2118"
                    strokeWidth="3.5"
                    strokeLinecap="round"
                />
                <g className="report-officer-mouth report-officer-mouth--wide">
                    <path d="M59 57q11 16 22 0q-11 5-22 0z" fill="#40291f" />
                    <path d="M67 66q3 5 7 1q-3-2-7-1z" fill="#ff8fa3" />
                </g>

                <path d="M42 31q2-23 28-23t28 23z" fill="#1b2c53" />
                <rect x="39" y="28" width="62" height="10" rx="5" fill="#101d3b" />
                <path d="M70 12l8 3v6q0 6-8 9-8-3-8-9v-6z" fill="url(#report-officer-badge)" />
            </g>

            <g transform="rotate(-8 60 104)">
                <g className="report-officer-pad">
                    <rect x="30" y="82" width="58" height="44" rx="7" fill="#f8fafc" />
                    <rect x="30" y="82" width="58" height="44" rx="7" fill="none" stroke="#c2cddc" strokeWidth="2" />
                    <rect x="48" y="77" width="22" height="8" rx="4" fill="#93a3b8" />
                    <rect x="37" y="91" width="28" height="4" rx="2" fill="url(#report-officer-badge)" />

                    <g className="report-officer-ink">
                        <path className="report-officer-ink-line report-officer-ink-line--1" d="M37 103h42" />
                        <path className="report-officer-ink-line report-officer-ink-line--2" d="M37 111h38" />
                        <path className="report-officer-ink-line report-officer-ink-line--3" d="M37 119h28" />
                    </g>
                </g>
            </g>

            <g className="report-officer-arm">
                <path
                    d="M101 82q-1 14-13 22"
                    fill="none"
                    stroke="#22345f"
                    strokeWidth="13"
                    strokeLinecap="round"
                />
                <path d="M91 97L70 113" stroke="#3b82f6" strokeWidth="5.5" strokeLinecap="round" />
                <path d="M70 113l-4 4" stroke="#e2e8f0" strokeWidth="4.5" strokeLinecap="round" />
                <circle cx="86" cy="105" r="8.5" fill="#ffd9b8" />
            </g>
        </svg>
    );
}
