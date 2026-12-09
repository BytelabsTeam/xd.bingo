import { XdLoader } from '@/components/ui/XdLoader';

export function LoadingScreen() {
    return (
        <section id="screen-loading" className="screen active screen-loading">
            <XdLoader />
        </section>
    );
}
