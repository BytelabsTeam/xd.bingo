/**
 * ورودی تاریخ تولد شمسی با جداکننده /
 * قابل استفاده در مینی‌اپ‌ها و فرم‌های دیگر.
 */
(function (global) {
    'use strict';

    const PERSIAN_ZERO = 0x06f0;
    const ARABIC_ZERO = 0x0660;

    function gregorianToJalali(gy, gm, gd) {
        const gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        const gy2 = gm > 2 ? gy + 1 : gy;
        let days = 355666 + (365 * gy) + Math.floor((gy2 + 3) / 4)
            - Math.floor((gy2 + 99) / 100) + Math.floor((gy2 + 399) / 400)
            + gd + gDaysInMonth[gm - 1];
        let jy = -1595 + (33 * Math.floor(days / 12053));
        days %= 12053;
        jy += 4 * Math.floor(days / 1461);
        days %= 1461;
        if (days > 365) {
            jy += Math.floor((days - 1) / 365);
            days = (days - 1) % 365;
        }
        const jm = days < 186 ? 1 + Math.floor(days / 31) : 7 + Math.floor((days - 186) / 30);
        const jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30);
        return [jy, jm, jd];
    }

    function todayJalali() {
        const now = new Date();
        return gregorianToJalali(now.getFullYear(), now.getMonth() + 1, now.getDate());
    }

    function toAsciiDigits(value) {
        return String(value)
            .replace(/[۰-۹]/g, (ch) => String(ch.charCodeAt(0) - PERSIAN_ZERO))
            .replace(/[٠-٩]/g, (ch) => String(ch.charCodeAt(0) - ARABIC_ZERO));
    }

    function formatInput(raw) {
        const digits = toAsciiDigits(raw).replace(/\D/g, '').slice(0, 8);
        if (digits.length <= 4) {
            return digits;
        }
        if (digits.length <= 6) {
            return digits.slice(0, 4) + '/' + digits.slice(4);
        }
        return digits.slice(0, 4) + '/' + digits.slice(4, 6) + '/' + digits.slice(6);
    }

    function formatFromParts(year, month, day) {
        if (!year || !month || !day) {
            return '';
        }
        return String(year) + '/'
            + String(month).padStart(2, '0') + '/'
            + String(day).padStart(2, '0');
    }

    function parseInput(value) {
        const formatted = formatInput(value);
        const parts = formatted.split('/');
        if (parts.length !== 3 || parts[0].length !== 4) {
            return null;
        }
        return {
            year: parseInt(parts[0], 10),
            month: parseInt(parts[1], 10),
            day: parseInt(parts[2], 10),
        };
    }

    function isValidDate(year, month, day) {
        if (Number.isNaN(year) || Number.isNaN(month) || Number.isNaN(day)) {
            return false;
        }
        if (month < 1 || month > 12) {
            return false;
        }
        const maxDay = month <= 6 ? 31 : (month <= 11 ? 30 : 29);
        return day >= 1 && day <= maxDay;
    }

    function ageFromBirth(year, month, day) {
        const [todayYear, todayMonth, todayDay] = todayJalali();
        let age = todayYear - year;
        if (month > todayMonth || (month === todayMonth && day > todayDay)) {
            age -= 1;
        }
        return Math.max(0, age);
    }

    function isAllowed(year, month, day, minAge, maxAge) {
        if (!isValidDate(year, month, day)) {
            return false;
        }
        const [todayYear] = todayJalali();
        if (year > todayYear) {
            return false;
        }
        const age = ageFromBirth(year, month, day);
        return age >= minAge && age <= maxAge;
    }

    function birthPartsFromAge(age) {
        const [todayYear, todayMonth, todayDay] = todayJalali();
        return {
            year: todayYear - age,
            month: todayMonth,
            day: todayDay,
        };
    }

    function wireInput(inputId) {
        const input = document.getElementById(inputId);
        if (!input) {
            return;
        }

        input.addEventListener('input', () => {
            const formatted = formatInput(input.value);
            if (input.value !== formatted) {
                input.value = formatted;
            }
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Backspace' && input.value.endsWith('/')) {
                event.preventDefault();
                input.value = input.value.slice(0, -1);
            }
        });
    }

    global.JalaliBirthDateInput = {
        toAsciiDigits,
        formatInput,
        formatFromParts,
        parseInput,
        isValidDate,
        ageFromBirth,
        birthPartsFromAge,
        isAllowed,
        wireInput,
        defaultConstraints: { minAge: 16, maxAge: 80 },
    };
})(typeof window !== 'undefined' ? window : globalThis);
