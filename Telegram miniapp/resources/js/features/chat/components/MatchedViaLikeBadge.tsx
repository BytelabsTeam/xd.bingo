import { IconMatchHeart } from '@/components/ui/AppIcon';

interface MatchedViaLikeBadgeProps {
    className?: string;
    size?: number;
}

/** Animated mutual-like heart shown next to partner names. */
export function MatchedViaLikeBadge({ className = '', size = 16 }: MatchedViaLikeBadgeProps) {
    return (
        <span
            className={`matched-via-like-badge${className ? ` ${className}` : ''}`}
            title="مچ از طریق لایک"
            aria-label="مچ از طریق لایک"
        >
            <IconMatchHeart filled width={size} height={size} className="matched-via-like-badge__heart" />
        </span>
    );
}
