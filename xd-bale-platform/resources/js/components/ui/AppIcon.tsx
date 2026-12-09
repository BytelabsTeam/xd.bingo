import { useId, type SVGProps } from 'react';

type IconProps = SVGProps<SVGSVGElement> & { filled?: boolean };

/** Branded coin asset used by img tags and IconCoin. */
export const COIN_IMAGE_SRC = '/images/coin.svg';

export function IconDiscover({ filled, ...props }: IconProps) {
    return (
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <rect
                x="3.5" y="3.5" width="7.5" height="7.5" rx="2"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor" strokeWidth={filled ? 0 : 1.75}
            />
            <rect
                x="13" y="3.5" width="7.5" height="7.5" rx="2"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor" strokeWidth={filled ? 0 : 1.75}
            />
            <rect
                x="3.5" y="13" width="7.5" height="7.5" rx="2"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor" strokeWidth={filled ? 0 : 1.75}
            />
            <circle
                cx="16.75" cy="16.75" r="3.75"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor" strokeWidth={filled ? 0 : 1.75}
            />
        </svg>
    );
}

export function IconHome({ filled, ...props }: IconProps) {
    if (filled) {
        return (
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
                <path
                    d="M21.762 8.78598L14.762 2.10598C14.0186 1.39428 13.0292 0.997009 12 0.997009C10.9708 0.997009 9.9814 1.39428 9.238 2.10598L2.238 8.78698C1.84756 9.16105 1.53666 9.6101 1.32393 10.1072C1.1112 10.6043 1.00102 11.1393 1 11.68V19C1 21.206 2.794 23 5 23H8.005C8.27022 23 8.52457 22.8946 8.71211 22.7071C8.89964 22.5196 9.005 22.2652 9.005 22V14.997C9.005 14.2021 9.32076 13.4398 9.8828 12.8778C10.4448 12.3157 11.2071 12 12.002 12C12.7969 12 13.5592 12.3157 14.1212 12.8778C14.6832 13.4398 14.999 14.2021 14.999 14.997V22C14.999 22.2652 15.1044 22.5196 15.2919 22.7071C15.4794 22.8946 15.7338 23 15.999 23H19C21.206 23 23 21.206 23 19V11.68C22.9989 11.1391 22.8888 10.604 22.676 10.1068C22.4633 9.6095 22.1524 9.16027 21.762 8.78598Z"
                    fill="currentColor"
                />
            </svg>
        );
    }
    return (
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M21.762 8.786L14.762 2.106C13.266 0.679999 10.734 0.679999 9.238 2.106L2.238 8.787C1.84756 9.16107 1.53666 9.61012 1.32393 10.1072C1.1112 10.6043 1.00102 11.1393 1 11.68V20C1 21.654 2.346 23 4 23H9.005C9.27022 23 9.52457 22.8946 9.71211 22.7071C9.89964 22.5196 10.005 22.2652 10.005 22L10 15C10 13.897 10.897 13 12 13C13.09 13 13.98 13.877 14 14.962L13.999 22C13.999 22.2652 14.1044 22.5196 14.2919 22.7071C14.4794 22.8946 14.7338 23 14.999 23H20C21.654 23 23 21.654 23 20V11.68C22.9989 11.1392 22.8887 10.6041 22.6759 10.1068C22.4632 9.60956 22.1524 9.16033 21.762 8.786ZM21 20C21 20.2652 20.8946 20.5196 20.7071 20.7071C20.5196 20.8946 20.2652 21 20 21H15.999L16 15C16 12.794 14.206 11 12 11C9.794 11 8 12.794 8 15L8.005 21H4C3.73478 21 3.48043 20.8946 3.29289 20.7071C3.10536 20.5196 3 20.2652 3 20V11.68C3 11.137 3.226 10.61 3.62 10.233L10.62 3.553C11.367 2.839 12.633 2.839 13.38 3.553L20.38 10.233C20.774 10.609 21 11.137 21 11.681V20Z"
                fill="currentColor"
            />
        </svg>
    );
}

export function IconPaperPlane({ filled, ...props }: IconProps) {
    if (filled) {
        return (
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
                <path
                    d="M13.973 20.046L21.77 6.928C22.8 5.195 21.55 3 19.535 3H4.46596C2.13796 3 0.983955 5.825 2.64596 7.456L7.48796 12.208L9.21096 19.329C9.75896 21.595 12.782 22.05 13.973 20.046Z"
                    fill="currentColor"
                    stroke="currentColor"
                    strokeWidth="2"
                    strokeLinejoin="round"
                />
                <path
                    d="M6 13.1346L15.515 7.64111"
                    stroke="#D9D9D9"
                    strokeWidth="2"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
            </svg>
        );
    }
    return (
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M13.973 20.046L21.77 6.928C22.8 5.195 21.55 3 19.535 3H4.46596C2.13796 3 0.983955 5.825 2.64596 7.456L7.48796 12.208L9.21096 19.329C9.75896 21.595 12.782 22.05 13.973 20.046Z"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinejoin="round"
            />
            <path
                d="M7.5 12.2685L15.515 7.64099"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function IconMapPin(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M12 22s7-5.33 7-12a7 7 0 1 0-14 0c0 6.67 7 12 7 12z" />
            <circle cx="12" cy="10" r="2.5" />
        </svg>
    );
}

/** Lightning bolt for Discovery Boost entry + landing. */
export function IconBolt({ filled, ...props }: IconProps) {
    return (
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M13.2 2.5 5.8 13.2h5.1L10.1 21.5l8.1-12.1h-5.4L13.2 2.5Z"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor"
                strokeWidth="1.85"
                strokeLinejoin="round"
                strokeLinecap="round"
            />
        </svg>
    );
}

export function IconSparkles({ filled, ...props }: IconProps) {
    if (filled) {
        return (
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
                <path
                    d="M11.017 2.81395C11.0598 2.58456 11.1815 2.37737 11.3611 2.22827C11.5406 2.07917 11.7666 1.99756 12 1.99756C12.2333 1.99756 12.4593 2.07917 12.6389 2.22827C12.8184 2.37737 12.9401 2.58456 12.983 2.81395L14.034 8.37195C14.1086 8.7671 14.3006 9.13057 14.585 9.41492C14.8693 9.69928 15.2328 9.89131 15.628 9.96595L21.186 11.017C21.4153 11.0598 21.6225 11.1815 21.7716 11.3611C21.9207 11.5406 22.0023 11.7666 22.0023 12C22.0023 12.2333 21.9207 12.4593 21.7716 12.6389C21.6225 12.8184 21.4153 12.9401 21.186 12.983L15.628 14.034C15.2328 14.1086 14.8693 14.3006 14.585 14.585C14.3006 14.8693 14.1086 15.2328 14.034 15.628L12.983 21.186C12.9401 21.4153 12.8184 21.6225 12.6389 21.7716C12.4593 21.9207 12.2333 22.0023 12 22.0023C11.7666 22.0023 11.5406 21.9207 11.3611 21.7716C11.1815 21.6225 11.0598 21.4153 11.017 21.186L9.96595 15.628C9.89131 15.2328 9.69928 14.8693 9.41492 14.585C9.13057 14.3006 8.7671 14.1086 8.37195 14.034L2.81395 12.983C2.58456 12.9401 2.37737 12.8184 2.22827 12.6389C2.07917 12.4593 1.99756 12.2333 1.99756 12C1.99756 11.7666 2.07917 11.5406 2.22827 11.3611C2.37737 11.1815 2.58456 11.0598 2.81395 11.017L8.37195 9.96595C8.7671 9.89131 9.13057 9.69928 9.41492 9.41492C9.69928 9.13057 9.89131 8.7671 9.96595 8.37195L11.017 2.81395Z"
                    fill="currentColor"
                    stroke="currentColor"
                    strokeWidth="1.8"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
                <path d="M20 2V6" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
                <path d="M22 4H18" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
                <path
                    d="M4 22C5.10457 22 6 21.1046 6 20C6 18.8954 5.10457 18 4 18C2.89543 18 2 18.8954 2 20C2 21.1046 2.89543 22 4 22Z"
                    stroke="currentColor"
                    strokeWidth="1.8"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
            </svg>
        );
    }
    return (
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M11.017 2.81401C11.0598 2.58462 11.1815 2.37743 11.3611 2.22833C11.5406 2.07924 11.7666 1.99762 12 1.99762C12.2333 1.99762 12.4593 2.07924 12.6389 2.22833C12.8184 2.37743 12.9401 2.58462 12.983 2.81401L14.034 8.37201C14.1086 8.76716 14.3006 9.13063 14.585 9.41498C14.8693 9.69934 15.2328 9.89137 15.628 9.96601L21.186 11.017C21.4153 11.0599 21.6225 11.1816 21.7716 11.3611C21.9207 11.5406 22.0023 11.7667 22.0023 12C22.0023 12.2334 21.9207 12.4594 21.7716 12.6389C21.6225 12.8184 21.4153 12.9402 21.186 12.983L15.628 14.034C15.2328 14.1087 14.8693 14.3007 14.585 14.585C14.3006 14.8694 14.1086 15.2329 14.034 15.628L12.983 21.186C12.9401 21.4154 12.8184 21.6226 12.6389 21.7717C12.4593 21.9208 12.2333 22.0024 12 22.0024C11.7666 22.0024 11.5406 21.9208 11.3611 21.7717C11.1815 21.6226 11.0598 21.4154 11.017 21.186L9.96595 15.628C9.89131 15.2329 9.69928 14.8694 9.41492 14.585C9.13057 14.3007 8.7671 14.1087 8.37195 14.034L2.81395 12.983C2.58456 12.9402 2.37737 12.8184 2.22827 12.6389C2.07917 12.4594 1.99756 12.2334 1.99756 12C1.99756 11.7667 2.07917 11.5406 2.22827 11.3611C2.37737 11.1816 2.58456 11.0599 2.81395 11.017L8.37195 9.96601C8.7671 9.89137 9.13057 9.69934 9.41492 9.41498C9.69928 9.13063 9.89131 8.76716 9.96595 8.37201L11.017 2.81401Z"
                stroke="currentColor"
                strokeWidth="1.8"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <path d="M20 2V6" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
            <path d="M22 4H18" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
            <path
                d="M4 22C5.10457 22 6 21.1046 6 20C6 18.8954 5.10457 18 4 18C2.89543 18 2 18.8954 2 20C2 21.1046 2.89543 22 4 22Z"
                stroke="currentColor"
                strokeWidth="1.8"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

/** Heart used for like UI across discovery, likes inbox, and notifications. */
export function IconHeart({ filled, ...props }: IconProps) {
    if (filled) {
        return (
            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" {...props}>
                <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z" />
            </svg>
        );
    }
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z" />
        </svg>
    );
}

/** @deprecated Use IconHeart — kept as alias for older like imports. */
export const IconThumbsUp = IconHeart;

export function IconMatchHeart({ filled, ...props }: IconProps) {
    return <IconHeart filled={filled} {...props} />;
}

export function IconHand(props: SVGProps<SVGSVGElement>) {
    return (
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M18 11V6C18 5.46957 17.7893 4.96086 17.4142 4.58579C17.0391 4.21071 16.5304 4 16 4C15.4696 4 14.9609 4.21071 14.5858 4.58579C14.2107 4.96086 14 5.46957 14 6"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <path
                d="M14 10V4C14 3.46957 13.7893 2.96086 13.4142 2.58579C13.0391 2.21071 12.5304 2 12 2C11.4696 2 10.9609 2.21071 10.5858 2.58579C10.2107 2.96086 10 3.46957 10 4V6"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <path
                d="M10 10.5V6C10 5.46957 9.78929 4.96086 9.41421 4.58579C9.03914 4.21071 8.53043 4 8 4C7.46957 4 6.96086 4.21071 6.58579 4.58579C6.21071 4.96086 6 5.46957 6 6V14"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <path
                d="M18 8C18 7.46957 18.2107 6.96086 18.5858 6.58579C18.9608 6.21071 19.4695 6 20 6C20.5304 6 21.0391 6.21071 21.4142 6.58579C21.7893 6.96086 22 7.46957 22 8V14C22 16.1217 21.1571 18.1566 19.6568 19.6569C18.1565 21.1571 16.1217 22 14 22H12C9.19998 22 7.49998 21.14 6.00998 19.66L2.40998 16.06C2.06592 15.6789 1.88157 15.1802 1.89511 14.6669C1.90864 14.1537 2.11903 13.6653 2.4827 13.303C2.84638 12.9406 3.33548 12.7319 3.84875 12.7202C4.36202 12.7085 4.86014 12.8946 5.23998 13.24L6.99998 15"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function IconChat({ filled, ...props }: IconProps) {
    return (
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M4.5 5.5h15a2 2 0 0 1 2 2v8.5a2 2 0 0 1-2 2H9.5L4.5 20.5V7.5a2 2 0 0 1 2-2z"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor" strokeWidth={filled ? 0 : 1.75} strokeLinejoin="round"
            />
            {!filled ? (
                <>
                    <path d="M8.5 10.5h7" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" />
                    <path d="M8.5 13.5h4.5" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" />
                </>
            ) : null}
        </svg>
    );
}

export function IconProfile({ filled, ...props }: IconProps) {
    return (
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <circle
                cx="12" cy="8.5" r="4"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor" strokeWidth={filled ? 0 : 1.75}
            />
            <path
                d="M5.5 20.5c0-3.6 2.9-6.5 6.5-6.5s6.5 2.9 6.5 6.5"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor" strokeWidth={filled ? 0 : 1.75} strokeLinecap="round"
            />
        </svg>
    );
}

export function IconGamepad({ filled, ...props }: IconProps) {
    return (
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M7 7.5h10a4.5 4.5 0 0 1 4.4 3.6l1 5.2a2.4 2.4 0 0 1-2.4 2.9l-1.6-2.3a2 2 0 0 0-1.6-.85H8.2a2 2 0 0 0-1.6.85L5 19.2a2.4 2.4 0 0 1-2.4-2.9l1-5.2A4.5 4.5 0 0 1 7 7.5z"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor" strokeWidth={filled ? 0 : 1.75} strokeLinejoin="round"
            />
            {!filled ? (
                <>
                    <path d="M6.5 10.5v2.5M5.25 11.75h2.5" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" />
                    <circle cx="15.5" cy="10.75" r="0.75" fill="currentColor" stroke="none" />
                    <circle cx="13.25" cy="12.75" r="0.75" fill="currentColor" stroke="none" />
                </>
            ) : (
                <>
                    <path d="M6.5 10.5v2.5M5.25 11.75h2.5" stroke="currentColor" strokeWidth="1.4" strokeLinecap="round" opacity="0.35" />
                    <circle cx="15.5" cy="10.75" r="1" fill="currentColor" opacity="0.35" />
                    <circle cx="13.25" cy="12.75" r="1" fill="currentColor" opacity="0.35" />
                </>
            )}
        </svg>
    );
}

export function IconSearch({ filled, ...props }: IconProps) {
    return (
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <circle
                cx="10.5"
                cy="10.5"
                r="6.25"
                fill={filled ? 'currentColor' : 'none'}
                stroke="currentColor"
                strokeWidth={filled ? 0 : 1.75}
                opacity={filled ? 0.22 : 1}
            />
            <circle
                cx="10.5"
                cy="10.5"
                r="6.25"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.75"
            />
            <path
                d="M15.6 15.6 20 20"
                stroke="currentColor"
                strokeWidth="1.75"
                strokeLinecap="round"
            />
        </svg>
    );
}

export function IconFilter({ filled, ...props }: IconProps) {
    return (
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M4 6h16M7 12h10M10 18h4"
                stroke="currentColor"
                strokeWidth="1.75"
                strokeLinecap="round"
                opacity={filled ? 0.35 : 1}
            />
            <path
                d="M4 6h16M7 12h10M10 18h4"
                stroke="currentColor"
                strokeWidth="1.75"
                strokeLinecap="round"
            />
        </svg>
    );
}

export function IconMenu(props: SVGProps<SVGSVGElement>) {
    return (
        <svg width="20" height="14" viewBox="0 0 20 14" fill="none" aria-hidden="true" {...props}>
            <rect width="10" height="2" rx="1" fill="currentColor" />
            <rect y="6" width="20" height="2" rx="1" fill="currentColor" />
            <rect x="11" y="12" width="9" height="2" rx="1" fill="currentColor" />
        </svg>
    );
}

export function IconChevronLeft(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true" {...props}>
            <polyline points="15 18 9 12 15 6"/>
        </svg>
    );
}

export function IconChevronDown(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true" {...props}>
            <polyline points="6 9 12 15 18 9"/>
        </svg>
    );
}

export function IconCheck(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <polyline points="20 6 9 17 4 12" />
        </svg>
    );
}

export function IconClose(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true" {...props}>
            <path d="M18 6L6 18M6 6l12 12"/>
        </svg>
    );
}

export function IconRetry(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M21 12a9 9 0 1 1-3-6.7" />
            <path d="M21 4v5h-5" />
        </svg>
    );
}

export function IconAlertCircle(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <circle cx="12" cy="12" r="9" />
            <path d="M12 8v5" />
            <circle cx="12" cy="16.5" r="0.75" fill="currentColor" stroke="none" />
        </svg>
    );
}

export function IconTrash(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6" />
            <path d="M10 11v5M14 11v5" />
        </svg>
    );
}

export function IconCreditCardPlus(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M16 17h6" />
            <path d="M19 14v6" />
            <path d="M22 10H2" />
            <path d="M22 11.354V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2h8.536" />
        </svg>
    );
}

export function IconCreditCardMinus(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M16 17h6" />
            <path d="M22 10H2" />
            <path d="M22 13V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2h8.536" />
        </svg>
    );
}

export function IconCopy(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <rect x="9" y="9" width="13" height="13" rx="2" />
            <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
        </svg>
    );
}

export function IconEdit(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true" {...props}>
            <path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
        </svg>
    );
}

export function IconEditProfile(props: SVGProps<SVGSVGElement>) {
    return (
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M11.5 15H7C5.93913 15 4.92172 15.4214 4.17157 16.1716C3.42143 16.9217 3 17.9391 3 19V21"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <path
                d="M21.378 16.6259C21.7763 16.2275 22.0001 15.6873 22.0001 15.1239C22.0001 14.5605 21.7763 14.0203 21.378 13.6219C20.9796 13.2235 20.4393 12.9998 19.876 12.9998C19.3126 12.9998 18.7723 13.2235 18.374 13.6219L14.364 17.6339C14.1262 17.8715 13.9522 18.1652 13.858 18.4879L13.021 21.3579C12.9959 21.444 12.9944 21.5352 13.0166 21.622C13.0389 21.7088 13.084 21.7881 13.1474 21.8515C13.2108 21.9148 13.2901 21.96 13.3769 21.9823C13.4637 22.0045 13.5549 22.003 13.641 21.9779L16.511 21.1409C16.8336 21.0467 17.1274 20.8727 17.365 20.6349L21.378 16.6259Z"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <path
                d="M10 11C12.2091 11 14 9.20914 14 7C14 4.79086 12.2091 3 10 3C7.79086 3 6 4.79086 6 7C6 9.20914 7.79086 11 10 11Z"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function IconUserPlus(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <circle cx="9.5" cy="8" r="3.25" />
            <path d="M3.5 19.5c0-3.1 2.5-5.5 6-5.5s6 2.4 6 5.5" />
            <path d="M17.5 8v6M14.5 11h6" />
        </svg>
    );
}

export function IconCoin(props: SVGProps<SVGSVGElement>) {
    const uid = useId().replace(/:/g, '');
    const innerShadow = `coin_inner_${uid}`;
    const dropShadow = `coin_drop_${uid}`;

    return (
        <svg width="70" height="70" viewBox="0 0 70 70" fill="none" aria-hidden="true" {...props}>
            <g filter={`url(#${innerShadow})`}>
                <circle cx="35" cy="35" r="34.5" fill="#FFE100" />
            </g>
            <circle cx="35" cy="35" r="34.75" stroke="black" strokeWidth="0.5" />
            <circle cx="34.9999" cy="35.0003" r="29.65" fill="#C18400" stroke="black" strokeWidth="0.5" />
            <g filter={`url(#${dropShadow})`}>
                <path
                    d="M18.8999 32.4471C18.8999 30.6421 19.4434 28.8796 20.4586 27.3923C21.4738 25.905 22.9128 24.763 24.5858 24.117C26.2587 23.471 28.0868 23.3515 29.8286 23.7742C31.5703 24.1969 33.1439 25.1419 34.3414 26.4845C34.4257 26.5754 34.5277 26.6478 34.6409 26.6973C34.7542 26.7468 34.8764 26.7724 34.9998 26.7724C35.1233 26.7724 35.2455 26.7468 35.3588 26.6973C35.472 26.6478 35.574 26.5754 35.6583 26.4845C36.8521 25.1332 38.426 24.1802 40.1706 23.7524C41.9152 23.3246 43.7477 23.4422 45.4244 24.0896C47.101 24.737 48.5421 25.8835 49.556 27.3765C50.5699 28.8695 51.1084 30.6381 51.0998 32.4471C51.0998 36.1615 48.6848 38.9351 46.2698 41.3682L37.4277 49.9859C37.1277 50.3331 36.7579 50.6119 36.3427 50.8039C35.9275 50.996 35.4765 51.0968 35.0196 51.0997C34.5628 51.1026 34.1106 51.0075 33.693 50.8208C33.2754 50.6341 32.9021 50.36 32.5977 50.0168L23.7299 41.3682C21.3149 38.9351 18.8999 36.1777 18.8999 32.4471Z"
                    fill="#FCDF09"
                />
            </g>
            <defs>
                <filter
                    id={innerShadow}
                    x="0"
                    y="0"
                    width="70"
                    height="70"
                    filterUnits="userSpaceOnUse"
                    colorInterpolationFilters="sRGB"
                >
                    <feFlood floodOpacity="0" result="BackgroundImageFix" />
                    <feBlend mode="normal" in="SourceGraphic" in2="BackgroundImageFix" result="shape" />
                    <feColorMatrix
                        in="SourceAlpha"
                        type="matrix"
                        values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 127 0"
                        result="hardAlpha"
                    />
                    <feOffset />
                    <feGaussianBlur stdDeviation="2" />
                    <feComposite in2="hardAlpha" operator="arithmetic" k2="-1" k3="1" />
                    <feColorMatrix type="matrix" values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0.25 0" />
                    <feBlend mode="normal" in2="shape" result={`effect1_innerShadow_${uid}`} />
                </filter>
                <filter
                    id={dropShadow}
                    x="8.8999"
                    y="13.4998"
                    width="52.2"
                    height="47.6001"
                    filterUnits="userSpaceOnUse"
                    colorInterpolationFilters="sRGB"
                >
                    <feFlood floodOpacity="0" result="BackgroundImageFix" />
                    <feColorMatrix
                        in="SourceAlpha"
                        type="matrix"
                        values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 127 0"
                        result="hardAlpha"
                    />
                    <feOffset />
                    <feGaussianBlur stdDeviation="5" />
                    <feComposite in2="hardAlpha" operator="out" />
                    <feColorMatrix
                        type="matrix"
                        values="0 0 0 0 0.767308 0 0 0 0 0.737796 0 0 0 0 0.737796 0 0 0 0.42 0"
                    />
                    <feBlend mode="normal" in2="BackgroundImageFix" result={`effect1_dropShadow_${uid}`} />
                    <feBlend mode="normal" in="SourceGraphic" in2={`effect1_dropShadow_${uid}`} result="shape" />
                </filter>
            </defs>
        </svg>
    );
}

export function IconWallet(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 52 52" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" {...props}>
            <path
                d="M41.1667 15.1667V8.66667C41.1667 8.09203 40.9384 7.54093 40.5321 7.1346C40.1257 6.72827 39.5746 6.5 39 6.5H10.8333C9.68406 6.5 8.58186 6.95655 7.7692 7.7692C6.95655 8.58186 6.5 9.68406 6.5 10.8333C6.5 11.9826 6.95655 13.0848 7.7692 13.8975C8.58186 14.7101 9.68406 15.1667 10.8333 15.1667H43.3333C43.908 15.1667 44.4591 15.3949 44.8654 15.8013C45.2717 16.2076 45.5 16.7587 45.5 17.3333V26M45.5 26H39C37.8507 26 36.7485 26.4565 35.9359 27.2692C35.1232 28.0819 34.6667 29.1841 34.6667 30.3333C34.6667 31.4826 35.1232 32.5848 35.9359 33.3975C36.7485 34.2101 37.8507 34.6667 39 34.6667H45.5C46.0746 34.6667 46.6257 34.4384 47.0321 34.0321C47.4384 33.6257 47.6667 33.0746 47.6667 32.5V28.1667C47.6667 27.592 47.4384 27.0409 47.0321 26.6346C46.6257 26.2283 46.0746 26 45.5 26Z"
                stroke="currentColor"
                strokeWidth="3"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <path
                d="M6.5 10.8333V41.1666C6.5 42.3159 6.95655 43.4181 7.7692 44.2307C8.58186 45.0434 9.68406 45.4999 10.8333 45.4999H43.3333C43.908 45.4999 44.4591 45.2716 44.8654 44.8653C45.2717 44.459 45.5 43.9079 45.5 43.3333V34.6666"
                stroke="currentColor"
                strokeWidth="3"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function IconBlock(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true" {...props}>
            <circle cx="12" cy="12" r="9"/>
            <path d="M5 5l14 14"/>
        </svg>
    );
}

export function IconFlag(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z" />
            <line x1="4" y1="22" x2="4" y2="15" />
        </svg>
    );
}

export function IconReferral(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
            <circle cx="9" cy="7" r="4" />
            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
        </svg>
    );
}

export function IconSettings(props: SVGProps<SVGSVGElement>) {
    return (
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
            <path
                d="M9.67106 4.13591C9.72616 3.55625 9.99539 3.01795 10.4262 2.62619C10.8569 2.23442 11.4183 2.01733 12.0006 2.01733C12.5828 2.01733 13.1442 2.23442 13.575 2.62619C14.0057 3.01795 14.275 3.55625 14.3301 4.13591C14.3632 4.51036 14.486 4.87133 14.6882 5.18825C14.8904 5.50517 15.1659 5.76872 15.4915 5.95658C15.8171 6.14445 16.1832 6.25111 16.5588 6.26753C16.9343 6.28395 17.3083 6.20964 17.6491 6.05091C18.1782 5.81069 18.7777 5.77593 19.3311 5.95339C19.8844 6.13086 20.3519 6.50786 20.6426 7.01101C20.9333 7.51417 21.0263 8.10748 20.9037 8.67548C20.7811 9.24348 20.4515 9.74552 19.9791 10.0839C19.6714 10.2998 19.4203 10.5865 19.247 10.9199C19.0736 11.2533 18.9831 11.6236 18.9831 11.9994C18.9831 12.3752 19.0736 12.7455 19.247 13.0789C19.4203 13.4123 19.6714 13.6991 19.9791 13.9149C20.4515 14.2533 20.7811 14.7553 20.9037 15.3233C21.0263 15.8913 20.9333 16.4846 20.6426 16.9878C20.3519 17.491 19.8844 17.868 19.3311 18.0454C18.7777 18.2229 18.1782 18.1881 17.6491 17.9479C17.3083 17.7892 16.9343 17.7149 16.5588 17.7313C16.1832 17.7477 15.8171 17.8544 15.4915 18.0422C15.1659 18.2301 14.8904 18.4936 14.6882 18.8106C14.486 19.1275 14.3632 19.4885 14.3301 19.8629C14.275 20.4426 14.0057 20.9809 13.575 21.3726C13.1442 21.7644 12.5828 21.9815 12.0006 21.9815C11.4183 21.9815 10.8569 21.7644 10.4262 21.3726C9.99539 20.9809 9.72616 20.4426 9.67106 19.8629C9.638 19.4883 9.51516 19.1272 9.31293 18.8102C9.11069 18.4931 8.83503 18.2295 8.50929 18.0416C8.18355 17.8537 7.81733 17.7471 7.44164 17.7308C7.06595 17.7145 6.69186 17.789 6.35106 17.9479C5.82195 18.1881 5.22239 18.2229 4.66906 18.0454C4.11573 17.868 3.64823 17.491 3.35754 16.9878C3.06685 16.4846 2.97377 15.8913 3.09642 15.3233C3.21907 14.7553 3.54866 14.2533 4.02106 13.9149C4.32868 13.6991 4.57979 13.4123 4.75315 13.0789C4.92651 12.7455 5.01701 12.3752 5.01701 11.9994C5.01701 11.6236 4.92651 11.2533 4.75315 10.9199C4.57979 10.5865 4.32868 10.2998 4.02106 10.0839C3.54932 9.74535 3.22031 9.2435 3.09796 8.67589C2.97561 8.10828 3.06867 7.51545 3.35904 7.01262C3.64942 6.50979 4.11637 6.13288 4.66915 5.95515C5.22193 5.77741 5.82104 5.81154 6.35006 6.05091C6.69082 6.20964 7.0648 6.28395 7.44036 6.26753C7.81592 6.25111 8.18199 6.14445 8.5076 5.95658C8.8332 5.76872 9.10875 5.50517 9.31093 5.18825C9.5131 4.87133 9.63594 4.51036 9.66906 4.13591"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <path
                d="M12 15C13.6569 15 15 13.6569 15 12C15 10.3431 13.6569 9 12 9C10.3431 9 9 10.3431 9 12C9 13.6569 10.3431 15 12 15Z"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function IconSupport(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M4 14v-2a8 8 0 0 1 16 0v2" />
            <path d="M4 14a2 2 0 0 1 2-2h1v5H6a2 2 0 0 1-2-2v-1Z" />
            <path d="M20 14a2 2 0 0 0-2-2h-1v5h1a2 2 0 0 0 2-2v-1Z" />
            <path d="M17 17v1a3 3 0 0 1-3 3h-2" />
        </svg>
    );
}

export function IconFaq(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <rect x="3" y="3" width="18" height="18" rx="3" />
            <path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2.5-3 4.5" />
            <line x1="12" y1="17" x2="12.01" y2="17" />
        </svg>
    );
}

export function IconDocument(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
            <polyline points="14 2 14 8 20 8" />
            <line x1="8" y1="13" x2="16" y2="13" />
            <line x1="8" y1="17" x2="14" y2="17" />
        </svg>
    );
}

export function IconVerified(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" {...props}>
            <path d="M12 1.6 14.4 4l3.4-.5.4 3.4 3 1.7-1.6 3 1.6 3-3 1.7-.4 3.4L14.4 20 12 22.4 9.6 20l-3.4.5-.4-3.4-3-1.7L4.4 12 2.8 9l3-1.7.4-3.4L9.6 4 12 1.6Zm-1.3 13.7 6-6-1.5-1.5-4.5 4.5-2-2-1.5 1.5 3.5 3.5Z"/>
        </svg>
    );
}

export function IconInbox(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M22 12h-6l-2 3h-4l-2-3H2"/>
            <path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>
        </svg>
    );
}

export function IconPin({ filled, ...props }: IconProps) {
    if (filled) {
        return (
            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" {...props}>
                <path d="M16 3a1 1 0 0 1 0 2 1 1 0 0 0-1 1v4.76a2 2 0 0 0 1.11 1.79l1.78.9A2 2 0 0 1 20 15.24V16a1 1 0 0 1-1 1h-6v4a1 1 0 0 1-2 0v-4H5a1 1 0 0 1-1-1v-.76a2 2 0 0 1 1.11-1.79l1.78-.9A2 2 0 0 0 9 10.76V6a1 1 0 0 0-1-1 1 1 0 0 1 0-2h8z"/>
            </svg>
        );
    }
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <line x1="12" y1="17" x2="12" y2="22" />
            <path d="M9 10.76V6a1 1 0 0 0-1-1 1 1 0 0 1 0-2h8a1 1 0 0 1 0 2 1 1 0 0 0-1 1v4.76a2 2 0 0 0 1.11 1.79l1.78.9A2 2 0 0 1 19 15.24V16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-.76a2 2 0 0 1 1.11-1.79l1.78-.9A2 2 0 0 0 9 10.76Z" />
        </svg>
    );
}

export function IconBellOff({ ...props }: IconProps) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M13.73 21a2 2 0 0 1-3.46 0" />
            <path d="M18.63 13A17.9 17.9 0 0 1 18 8" />
            <path d="M6.26 6.26A5.86 5.86 0 0 0 6 8c0 7-3 9-3 9h14" />
            <path d="M10.3 3.3a5 5 0 0 1 7.7 4.7" />
            <line x1="1" y1="1" x2="23" y2="23" />
        </svg>
    );
}

/** Profile more-info — height / stature */
export function IconHeight(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M12 3v18" />
            <path d="M8 5l4-2 4 2" />
            <path d="M8 19l4 2 4-2" />
            <path d="M9 9h6M9 15h6" />
        </svg>
    );
}

/** Profile more-info — job / work */
export function IconBriefcase(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <rect x="3" y="7" width="18" height="13" rx="2" />
            <path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
            <path d="M3 13h18" />
        </svg>
    );
}

/** Profile more-info — education / field of study */
export function IconGraduationCap(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M22 10L12 5 2 10l10 5 10-5Z" />
            <path d="M6 12v5c0 .7 2.7 2 6 2s6-1.3 6-2v-5" />
            <path d="M22 10v6" />
        </svg>
    );
}

/** Profile more-info — exercise */
export function IconExercise(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <circle cx="12" cy="5" r="2.25" />
            <path d="M8.5 22l1.5-7 2-2 2 2 1.5 7" />
            <path d="M6 14l3.5-1.5L12 14l2.5-1.5L18 14" />
        </svg>
    );
}

/** Profile more-info — drinking */
export function IconWineGlass(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M8 3h8l-1 8a4 4 0 0 1-6 0L8 3Z" />
            <path d="M12 14v5" />
            <path d="M8 21h8" />
            <path d="M8.5 8h7" />
        </svg>
    );
}

/** Profile more-info — smoking */
export function IconSmoking(props: SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}>
            <path d="M3 15h12v3H3z" />
            <path d="M15 15h2.5a1.5 1.5 0 0 1 0 3H15" />
            <path d="M18 8c1.2.4 2 1.4 2 2.6" />
            <path d="M18 5c2 .6 3.5 2.3 3.5 4.4" />
        </svg>
    );
}
