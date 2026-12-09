const OTP_EXPIRY_PREFIX = 'nahsenas_otp_expires:';

export function normalizeIranPhone(input: string): string | null {
    let digits = input.replace(/\D/g, '');

    if (digits.startsWith('98') && digits.length === 12) {
        digits = digits.slice(2);
    }

    if (digits.startsWith('0')) {
        digits = digits.slice(1);
    }

    if (!/^9\d{9}$/.test(digits)) {
        return null;
    }

    return `+98${digits}`;
}

export function formatPhoneForDisplay(normalized: string): string {
    const digits = normalized.replace(/\D/g, '').slice(-10);
    return `0${digits}`;
}

export function getStoredOtpExpiry(normalizedPhone: string): string | null {
    return sessionStorage.getItem(`${OTP_EXPIRY_PREFIX}${normalizedPhone}`);
}

export function storeOtpExpiry(normalizedPhone: string, expiresAt: string): void {
    sessionStorage.setItem(`${OTP_EXPIRY_PREFIX}${normalizedPhone}`, expiresAt);
}

export function getRemainingSeconds(expiresAt: string): number {
    const diff = Math.floor((new Date(expiresAt).getTime() - Date.now()) / 1000);
    return Math.max(0, diff);
}

export function formatCountdown(seconds: number): string {
    const minutes = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return `${minutes}:${secs.toString().padStart(2, '0')}`;
}
