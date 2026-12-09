export interface TelegramSafeAreaInset {
    top: number;
    bottom: number;
    left: number;
    right: number;
}

/** Full Mini App themeParams — https://core.telegram.org/bots/webapps#themeparams */
export interface TelegramThemeParams {
    bg_color?: string;
    secondary_bg_color?: string;
    text_color?: string;
    hint_color?: string;
    link_color?: string;
    button_color?: string;
    button_text_color?: string;
    header_bg_color?: string;
    accent_text_color?: string;
    section_bg_color?: string;
    section_header_text_color?: string;
    subtitle_text_color?: string;
    destructive_text_color?: string;
    section_separator_color?: string;
    bottom_bar_bg_color?: string;
}

export interface TelegramBackButton {
    isVisible: boolean;
    show: () => void;
    hide: () => void;
    onClick: (callback: () => void) => void;
    offClick: (callback: () => void) => void;
}

export interface TelegramHapticFeedback {
    impactOccurred: (style: 'light' | 'medium' | 'heavy' | 'rigid' | 'soft') => void;
    notificationOccurred: (type: 'error' | 'success' | 'warning') => void;
    selectionChanged: () => void;
}

/** Bot API 8.0+ — https://core.telegram.org/bots/webapps#locationdata */
export interface TelegramLocationData {
    latitude: number;
    longitude: number;
    altitude: number | null;
    course: number | null;
    speed: number | null;
    horizontal_accuracy: number | null;
    vertical_accuracy: number | null;
    course_accuracy: number | null;
    speed_accuracy: number | null;
}

/** Bot API 8.0+ — https://core.telegram.org/bots/webapps#locationmanager */
export interface TelegramLocationManager {
    isInited: boolean;
    isLocationAvailable: boolean;
    isAccessRequested: boolean;
    isAccessGranted: boolean;
    init: (callback?: () => void) => TelegramLocationManager;
    getLocation: (callback: (locationData: TelegramLocationData | null) => void) => TelegramLocationManager;
    openSettings: () => TelegramLocationManager;
}

export interface TelegramWebApp {
    initData: string;
    initDataUnsafe: {
        start_param?: string;
        user?: { id: number; first_name?: string; last_name?: string; username?: string; language_code?: string };
    };
    themeParams: TelegramThemeParams;
    colorScheme?: 'light' | 'dark';
    platform?: string;
    isFullscreen?: boolean;
    safeAreaInset?: TelegramSafeAreaInset;
    contentSafeAreaInset?: TelegramSafeAreaInset;
    headerColor?: string;
    backgroundColor?: string;
    bottomBarColor?: string;
    ready: () => void;
    expand: () => void;
    close: () => void;
    disableVerticalSwipes?: () => void;
    enableVerticalSwipes?: () => void;
    requestFullscreen?: () => void;
    exitFullscreen?: () => void;
    setHeaderColor?: (color: string) => void;
    setBackgroundColor?: (color: string) => void;
    setBottomBarColor?: (color: string) => void;
    version?: string;
    isVersionAtLeast?: (version: string) => boolean;
    onEvent?: (eventType: string, handler: (...args: unknown[]) => void) => void;
    offEvent?: (eventType: string, handler: (...args: unknown[]) => void) => void;
    /** Bot API 8.0+ — share a PreparedInlineMessage previously saved by the bot. */
    shareMessage?: (msgId: string, callback?: (sent: boolean) => void) => void;
    openTelegramLink?: (url: string) => void;
    openLink?: (url: string, options?: { try_instant_view?: boolean }) => void;
    BackButton: TelegramBackButton;
    HapticFeedback?: TelegramHapticFeedback;
    /** Bot API 8.0+ location access via Telegram (not browser geolocation). */
    LocationManager?: TelegramLocationManager;
}

export interface TelegramContextValue {
    webApp: TelegramWebApp;
    initData: string;
    startParam: string;
    userId: string;
    isFullscreen: boolean;
    colorScheme: 'light' | 'dark';
}
