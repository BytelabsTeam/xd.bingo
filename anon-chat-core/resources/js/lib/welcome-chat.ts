export type RegistrationFlowStep =
    | 'askHasAccount'
    | 'enterPhone'
    | 'enterOtp'
    | 'enterDisplayName'
    | 'enterBirthDate'
    | 'enterGender';

export type RegistrationAccountIntent = 'login' | 'register';

export type RegistrationQuickReplyId = 'yes' | 'no' | 'male' | 'female' | 'ok';

export interface WelcomeChatMessage {
    id: number;
    role: 'assistant' | 'user';
    textKey?: string;
    textParams?: Record<string, string>;
    userText?: string;
    userPhotoUrl?: string;
    assistantText?: string;
    typing?: boolean;
    created_at: string;
}

/** @deprecated Use WelcomeChatMessage */
export type RegistrationChatMessage = WelcomeChatMessage;

const PERSIAN_DIGITS = '۰۱۲۳۴۵۶۷۸۹';

function toWesternDigits(value: string): string {
    return value.replace(/[۰-۹]/g, (char) => String(PERSIAN_DIGITS.indexOf(char)));
}

export function parseYesNoAnswer(text: string): 'yes' | 'no' | null {
    const normalized = text.trim().toLowerCase().replace(/[.!؟?،,\s]+$/u, '');

    if (['yes', 'y', 'بله', 'آره', 'اره', 'آری', 'درسته', 'درست'].includes(normalized)) {
        return 'yes';
    }

    if (['no', 'n', 'خیر', 'نه'].includes(normalized)) {
        return 'no';
    }

    return null;
}

export function parseGenderAnswer(text: string): 'Male' | 'Female' | null {
    const normalized = text.trim().toLowerCase();

    if (['male', 'm', 'مرد', 'پسر', 'آقا', 'اقا'].includes(normalized)) {
        return 'Male';
    }

    if (['female', 'f', 'زن', 'دختر', 'خانم'].includes(normalized)) {
        return 'Female';
    }

    return null;
}

const MIN_BIRTH_DATE = '1925-01-01';
const MIN_AGE_YEARS = 16;

function ageInYears(birthDate: Date, today: Date): number {
    let age = today.getFullYear() - birthDate.getFullYear();
    const monthDiff = today.getMonth() - birthDate.getMonth();
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
        age -= 1;
    }

    return age;
}

export function parseBirthDate(text: string): string | null {
    const western = toWesternDigits(text.trim());
    if (!/^\d{4}-\d{2}-\d{2}$/.test(western)) {
        return null;
    }

    const [year, month, day] = western.split('-').map((part) => Number.parseInt(part, 10));
    if ([year, month, day].some((part) => Number.isNaN(part))) {
        return null;
    }

    const date = new Date(year, month - 1, day);
    if (
        date.getFullYear() !== year ||
        date.getMonth() !== month - 1 ||
        date.getDate() !== day
    ) {
        return null;
    }

    const today = new Date();
    today.setHours(0, 0, 0, 0);
    date.setHours(0, 0, 0, 0);

    if (date >= today) {
        return null;
    }

    if (ageInYears(date, today) < MIN_AGE_YEARS) {
        return null;
    }

    if (western <= MIN_BIRTH_DATE) {
        return null;
    }

    return western;
}

export function welcomeMessageText(
    message: WelcomeChatMessage,
    t: (key: string, params?: Record<string, string>) => string,
): string {
    if (message.role === 'user') {
        return message.userText ?? '';
    }

    if (message.assistantText) {
        return message.assistantText;
    }

    return message.textKey ? t(message.textKey, message.textParams) : '';
}

export const registrationMessageText = welcomeMessageText;
