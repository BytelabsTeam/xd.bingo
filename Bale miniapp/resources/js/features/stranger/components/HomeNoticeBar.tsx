import { useStrangerStore } from '@/features/stranger/state/strangerStore';

export function HomeNoticeBar() {
    const homeNotice = useStrangerStore((s) => s.homeNotice);

    if (!homeNotice) {
        return null;
    }

    return (
        <p id="home-notice" className="home-notice">{homeNotice}</p>
    );
}
