import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { AnalyticsCacheBanner } from './AnalyticsCacheBanner';
import { AnalyticsSection } from './AnalyticsSection';
import { AnalyticsFunnelChart } from './AnalyticsFunnelChart';
import { AnalyticsHeatmapTable } from './AnalyticsHeatmapTable';

vi.mock('react-i18next', () => ({
    useTranslation: () => ({
        t: (key: string, opts?: Record<string, unknown>) => {
            if (key === 'admin.memberAnalytics.cache.updatedAt') {
                return `Updated: ${opts?.time ?? ''}`;
            }
            if (key === 'admin.memberAnalytics.cache.expiresAt') {
                return `Expires: ${opts?.time ?? ''}`;
            }
            if (key === 'admin.memberAnalytics.cache.refresh') {
                return 'Refresh now';
            }
            if (key === 'admin.memberAnalytics.help.demographics.title') {
                return 'Demographics help';
            }
            if (key === 'admin.memberAnalytics.help.demographics.intro') {
                return 'What this section shows';
            }
            if (key === 'admin.memberAnalytics.help.demographics.metrics' && opts?.returnObjects) {
                return ['Gender split', 'Age buckets'];
            }
            if (key === 'admin.memberAnalytics.help.open') {
                return 'About this section';
            }
            return key;
        },
    }),
}));

vi.mock('@/hooks/useLocale', () => ({
    useLocale: () => ({ locale: 'en' }),
}));

vi.mock('@/lib/utils', async () => {
    const actual = await vi.importActual<typeof import('@/lib/utils')>('@/lib/utils');
    return {
        ...actual,
        formatDateTime: (iso: string) => iso,
    };
});

describe('AnalyticsSection', () => {
    it('renders title and children', () => {
        render(
            <AnalyticsSection title="Demographics" description="About members">
                <p>Chart body</p>
            </AnalyticsSection>,
        );

        expect(screen.getByText('Demographics')).toBeInTheDocument();
        expect(screen.getByText('About members')).toBeInTheDocument();
        expect(screen.getByText('Chart body')).toBeInTheDocument();
    });

    it('opens help dialog when helpKey is provided', async () => {
        const user = userEvent.setup();

        render(
            <AnalyticsSection title="Demographics" helpKey="demographics">
                <p>Chart body</p>
            </AnalyticsSection>,
        );

        await user.click(screen.getByRole('button', { name: /About this section/i }));
        expect(screen.getByText('Demographics help')).toBeInTheDocument();
        expect(screen.getByText('What this section shows')).toBeInTheDocument();
        expect(screen.getByText('Gender split')).toBeInTheDocument();
    });
});

describe('AnalyticsCacheBanner', () => {
    it('calls onRefresh when refresh is clicked', async () => {
        const user = userEvent.setup();
        const onRefresh = vi.fn();

        const { getByRole, getByText } = render(
            <AnalyticsCacheBanner
                cachedAt="2026-07-17T12:00:00+00:00"
                expiresAt="2026-07-17T12:15:00+00:00"
                onRefresh={onRefresh}
            />,
        );

        expect(getByText(/Updated:/)).toBeInTheDocument();
        await user.click(getByRole('button', { name: /Refresh now/i }));
        expect(onRefresh).toHaveBeenCalledTimes(1);
    });

    it('disables refresh while refreshing', () => {
        const { getByRole } = render(
            <AnalyticsCacheBanner
                cachedAt="2026-07-17T12:00:00+00:00"
                expiresAt={null}
                isRefreshing
                onRefresh={() => undefined}
            />,
        );

        expect(getByRole('button', { name: /Refresh now/i })).toBeDisabled();
    });
});

describe('AnalyticsFunnelChart', () => {
    it('renders without crashing with funnel data', () => {
        const { container } = render(
            <AnalyticsFunnelChart
                data={[
                    { key: 'signed_up', name: 'Signed up', count: 100, percent_of_previous: 100 },
                    { key: 'completed', name: 'Completed', count: 40, percent_of_previous: 40 },
                ]}
            />,
        );

        expect(container.querySelector('.recharts-responsive-container')).toBeTruthy();
    });

    it('renders empty funnel gracefully', () => {
        const { container } = render(<AnalyticsFunnelChart data={[]} />);
        expect(container.querySelector('.recharts-responsive-container')).toBeTruthy();
    });
});

describe('AnalyticsHeatmapTable', () => {
    it('renders cohort retention cells', () => {
        render(
            <AnalyticsHeatmapTable
                weeks={[0, 1]}
                sizeLabel="Size"
                weekLabel={(w) => `W${w}`}
                cohorts={[
                    {
                        week_start: '2026-07-06',
                        cohort_size: 10,
                        retention: { '0': 100, '1': 40 },
                    },
                ]}
            />,
        );

        expect(screen.getByText('2026-07-06')).toBeInTheDocument();
        expect(screen.getByText('10')).toBeInTheDocument();
        expect(screen.getByText('100%')).toBeInTheDocument();
        expect(screen.getByText('40%')).toBeInTheDocument();
    });
});
