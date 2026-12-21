import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useLanguageStore } from '../../store/languageStore';
import { reply, stubStaffApi, success, type FakeCall } from '../../test/staffFetch';
import { deltaText, formatDeltaPercent } from '../../lib/insightFormat';
import OwnerInsight from './OwnerInsight';

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const summary = { orders_count: 40, delivered_count: 30, canceled_count: 3, refunded_count: 0, active_count: 7, revenue: '1250000.00', average_check: '41666.67' };
const weekdays = ['Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba', 'Yakshanba'].map((label, index) => ({ weekday: index + 1, label, days: 1, orders: index, delivered: index, revenue: `${index * 1000}.00` }));
const sales = {
  period: { from: '2026-10-12', to: '2026-10-18', days: 7, timezone: 'Asia/Tashkent', basis: 'created_at', group_by: 'day' },
  summary,
  weekdays,
  compare: 'previous_period',
  previous: { summary: { ...summary, revenue: '0.00' } },
  delta: {
    revenue: { absolute: '1250000.00', percent: null },
    orders_count: { absolute: -5, percent: -11 },
    average_check: { absolute: '0.00', percent: 0 },
  },
};
const cancellations = {
  summary: { orders_count: 40, canceled_count: 3, cancel_rate: '7.5', lost_revenue: '90000.00' },
  by_reason: [
    { reason: 'out_of_stock', label: 'Tugagan', count: 2, lost_revenue: '60000.00' },
    { reason: 'customer_request', label: "Mijoz so'rovi", count: 1, lost_revenue: '30000.00' },
    { reason: 'unspecified', label: "Ko'rsatilmagan", count: 0, lost_revenue: '0.00' },
  ],
};

let fakeCalls: FakeCall[];
let client: QueryClient;

beforeEach(() => {
  useLanguageStore.setState({ language: 'uz' });
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  ({ calls: fakeCalls } = stubStaffApi((call) => (call.path === '/owner/reports/sales' ? success(sales) : call.path === '/owner/reports/cancellations' ? success(cancellations) : reply(500))));
});
afterEach(() => client.clear());

const renderInsight = () =>
  render(
    <QueryClientProvider client={client}>
      <OwnerInsight period={{ from: '2026-10-12', to: '2026-10-18' }} />
    </QueryClientProvider>,
  );

describe('OwnerInsight', () => {
  it('asks nothing until it is opened, then shows the deltas, the weekdays and the top reasons', async () => {
    renderInsight();
    expect(fakeCalls).toHaveLength(0);

    fireEvent.click(screen.getByRole('button', { name: 'Batafsil tahlil' }));
    await waitFor(() => expect(screen.getAllByTestId('insight-weekday')).toHaveLength(7));

    const salesCall = fakeCalls.find((call) => call.path === '/owner/reports/sales')!;
    expect(salesCall.query).toMatchObject({ from: '2026-10-12', to: '2026-10-18', include: 'weekdays', compare: 'previous_period' });
    // percent null (earlier period 0) is "—", never 0% or ∞
    expect(screen.getByTestId('insight-delta-revenue').textContent?.replace(/\s/g, ' ')).toBe("+1 250 000 so'm · —");
    expect(screen.getByTestId('insight-delta-orders_count')).toHaveTextContent('−5 · −11%');
    expect(screen.getByTestId('insight-delta-average_check').textContent?.replace(/\s/g, ' ')).toBe("0 so'm · 0%");
    const reasons = await screen.findByText('Bekor qilish sabablari');
    const card = reasons.parentElement!;
    expect(within(card).getByText('Tugagan')).toBeInTheDocument();
    expect(within(card).queryByText("Ko'rsatilmagan")).not.toBeInTheDocument();
    expect(screen.getByText(/Asos: buyurtma joylashtirilgan sana/)).toBeInTheDocument();
  });

  it('says so, with a retry, when the cancellations fail to load', async () => {
    let calls = 0;
    stubStaffApi((call) => (call.path === '/owner/reports/sales' ? success(sales) : call.path === '/owner/reports/cancellations' ? (calls++ === 0 ? reply(500) : success(cancellations)) : reply(500)));
    renderInsight();
    fireEvent.click(screen.getByRole('button', { name: 'Batafsil tahlil' }));
    await waitFor(() => expect(screen.getAllByTestId('insight-weekday')).toHaveLength(7));
    const retry = await screen.findByRole('button', { name: /Qayta urinish/i });
    expect(screen.queryByText('Bekor qilish sabablari')).not.toBeInTheDocument();
    fireEvent.click(retry);
    expect(await screen.findByText('Tugagan')).toBeInTheDocument();
  });

  it('shows a zero difference unsigned and money with tiyin from the decimal string', () => {
    const plain = (text: string) => text.replace(/\s/g, ' ');
    expect(plain(deltaText({ absolute: '-0.004', percent: 0 }, true, 'uz'))).toBe("0 so'm · 0%");
    expect(plain(deltaText({ absolute: '-0.00', percent: 0 }, true, 'uz'))).toBe("0 so'm · 0%");
    expect(plain(deltaText({ absolute: '150000.50', percent: 3 }, true, 'uz'))).toBe("+150 000,50 so'm · +3%");
    expect(plain(deltaText({ absolute: '-20000.00', percent: -4 }, true, 'en'))).toBe('−20,000 UZS · −4%');
    expect(plain(deltaText({ absolute: '-0.40', percent: -1 }, true, 'uz'))).toBe("−0,40 so'm · −1%");
    expect(plain(deltaText({ absolute: '12345678901234567.25', percent: 1 }, true, 'uz'))).toBe("+12 345 678 901 234 567,25 so'm · +1%");
  });

  it('formats a percent without inventing one', () => {
    expect(formatDeltaPercent(null)).toBe('—');
    expect(formatDeltaPercent(12)).toBe('+12%');
    expect(deltaText(undefined, true, 'uz')).toBe('—');
  });
});
