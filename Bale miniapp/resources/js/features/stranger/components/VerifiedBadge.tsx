export function VerifiedBadge({ className = 'verified-badge user-card-verified' }: { className?: string }) {
    return (
        <span className={className} aria-label="هویت تأیید شده">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="15" height="15" aria-hidden="true">
                <path fill="currentColor" d="M12 1.6 14.4 4l3.4-.5.4 3.4 3 1.7-1.6 3 1.6 3-3 1.7-.4 3.4L14.4 20 12 22.4 9.6 20l-3.4.5-.4-3.4-3-1.7L4.4 12 2.8 9l3-1.7.4-3.4L9.6 4 12 1.6Zm-1.3 13.7 6-6-1.5-1.5-4.5 4.5-2-2-1.5 1.5 3.5 3.5Z"/>
            </svg>
        </span>
    );
}
