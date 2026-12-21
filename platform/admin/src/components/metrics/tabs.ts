// The tabs of Ko'rsatkichlar. Kept out of the client component so the page (a server component) can read `?tab=` with it.
export type MetricsTab = 'overview' | 'customers' | 'cohorts' | 'funnel';

export const METRICS_TABS: readonly MetricsTab[] = ['overview', 'customers', 'cohorts', 'funnel'];

export const isMetricsTab = (value: unknown): value is MetricsTab => typeof value === 'string' && (METRICS_TABS as readonly string[]).includes(value);
