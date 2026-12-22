import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useLanguageStore } from '../../store/languageStore';
import { reply, stubStaffApi, success, type FakeCall } from '../../test/staffFetch';
import OwnerProfitCard from './OwnerProfitCard';

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const summary = { dishes: 12, with_recipe: 9, no_recipe: 3, price_missing: 1, loss_making: 6, avg_food_cost_percent: '38.5' };
const loss = (id: number) => ({ product_name: `Taom ${id}`, variant_id: id, variant_name: id === 1 ? 'Katta' : null, price: '20000.00', unit_cost: '21500.50', margin: '-1500.50' });

let client: QueryClient;
let calls: FakeCall[];

function serve(permissions: string[], menu: unknown = success({ rows: [1, 2, 3, 4, 5, 6].map(loss), summary })) {
  ({ calls } = stubStaffApi((call) => (call.path === '/me/permissions' ? success({ role: 'owner', permissions }) : menu)));
}

const renderCard = () =>
  render(
    <QueryClientProvider client={client}>
      <OwnerProfitCard />
    </QueryClientProvider>,
  );

const plain = (element: HTMLElement) => element.textContent?.replace(/\s/g, ' ');

beforeEach(() => {
  useLanguageStore.setState({ language: 'uz' });
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
});
afterEach(() => client.clear());

describe('OwnerProfitCard', () => {
  it.each(['costs.view', 'costs.manage'])('shows the server figures and the five biggest losses with %s', async (permission) => {
    serve([permission]);
    renderCard();

    expect(await screen.findByTestId('cost-recipes')).toHaveTextContent('9 / 12');
    expect(screen.getByTestId('cost-losses')).toHaveTextContent('6');
    expect(screen.getByTestId('cost-food-cost')).toHaveTextContent('38.5%');
    const rows = screen.getAllByRole('listitem');
    expect(rows).toHaveLength(5);
    expect(plain(rows[0]!)).toBe("Taom 1 (Katta)Narx 20 000 so'm · tannarx 21 500,50 so'm−1 500,50 so'm");
    expect(calls.find((call) => call.path === '/owner/costing/menu')?.query).toEqual({ status: 'loss', sort: 'margin', direction: 'asc' });
  });

  it('asks nothing about costs and shows nothing without a cost permission', async () => {
    serve(['reports.view']);
    const { container } = renderCard();

    await vi.waitFor(() => expect(client.isFetching()).toBe(0));
    expect(calls.map((call) => call.path)).toEqual(['/me/permissions']);
    expect(container).toBeEmptyDOMElement();
  });

  it('asks for recipes when the store has none, never a made-up percent', async () => {
    serve(['costs.view'], success({ rows: [], summary: { ...summary, with_recipe: 0, loss_making: 0, avg_food_cost_percent: null } }));
    renderCard();

    expect(await screen.findByText(/Retsept hali kiritilmagan/)).toBeInTheDocument();
    expect(screen.queryByTestId('cost-food-cost')).not.toBeInTheDocument();
  });

  it('offers a retry when the figures fail to load', async () => {
    serve(['costs.view'], reply(500));
    renderCard();

    expect(await screen.findByRole('button', { name: /Qayta urinish/i })).toBeInTheDocument();
  });
});
