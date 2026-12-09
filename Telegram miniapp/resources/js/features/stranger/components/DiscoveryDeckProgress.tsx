import { discoveryDeckProgressPercent } from '../helpers/discoveryRail';

export function DiscoveryDeckProgress({
    currentIndex,
    totalCards,
    onEndSlide,
}: {
    currentIndex: number;
    totalCards: number;
    onEndSlide: boolean;
}) {
    if (totalCards <= 0 || onEndSlide) {
        return null;
    }

    const percent = discoveryDeckProgressPercent({
        currentIndex,
        totalCards,
        onEndSlide,
    });

    return (
        <div className="dc-brutal-progress">
            <div
                className="dc-brutal-progress__track"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent}
                aria-label={`پیشرفت کشف ${percent.toLocaleString('fa-IR')} درصد`}
            >
                <span
                    className="dc-brutal-progress__fill"
                    style={{ width: `${percent}%` }}
                />
            </div>
        </div>
    );
}
