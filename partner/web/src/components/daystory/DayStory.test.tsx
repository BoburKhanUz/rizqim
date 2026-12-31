import { screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createTranslator, LANGUAGES } from '@/i18n';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { askedDay } from '../reports/period';
import type { DayStory, StoryReason } from './dayStoryApi';
import { baseInWords, dayInWords } from './dayWords';
import { reason, REASONS, story, uncompared } from './storyFixtures';
import { reasonWords } from './storyWords';
import { YesterdayCard } from './YesterdayCard';
import { YesterdayView } from './YesterdayView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
const scope = vi.hoisted(() => ({ branchId: null as number | null }));
vi.mock('../shell/BranchScope', () => ({ useBranchScope: () => ({ branchId: scope.branchId }) }));

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'], now: new Date('2026-12-31T06:00:00Z') });
  setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } });
});
afterEach(() => {
  setSession(null);
  scope.branchId = null;
  vi.useRealTimers();
});

const answer = (over: Partial<DayStory> = {}) => mockFetch({ 'GET /api/v1/owner/reports/day-story': () => json({ success: true, message: 'ok', data: { ...story, ...over } }) });
const asked = (calls: Request[]) => Object.fromEntries(new URL(calls[0]!.url).searchParams);
const plain = (text: string) => text.replace(/\u00a0/g, ' ');

describe('Kechagi kun', () => {
  it('is the approved drawing: the figure, the difference in words, the reasons and the full report', async () => {
    const { calls } = answer();
    renderPage(<YesterdayView date={null} />);

    expect(await screen.findByText("4 120 000 so'm")).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: 'Kechagi kun' })).toBeInTheDocument();
    expect(screen.getByText('30-dekabr, chorshanba')).toBeInTheDocument();
    expect(screen.getByText('Foyda')).toBeInTheDocument();
    expect(screen.getByText("970 000 so'm kam")).toBeInTheDocument();
    expect(screen.getByText("o'tgan chorshanbaga nisbatan")).toBeInTheDocument();
    const rows = within(screen.getByRole('region', { name: 'Nega kamaydi' })).getAllByRole('listitem').map((row) => plain([...row.querySelectorAll('p')].map((p) => p.textContent).join(' | ')));
    expect(rows).toEqual([
      "Lag'mon erta tugadi | 14:10 dan keyin sotilmagan. O'tgan chorshanba shu soatdan keyin 22 ta sotilgan. | −585 200",
      "Chegirma ko'p berildi | 346 800 so'm berilgan. O'tgan safar 50 000 so'm edi. | −296 800",
      "Go'sht qimmatlashdi | Kilosi 95 000 dan 102 000 so'mga chiqqan, 34 kg ishlatilgan. | −238 000",
      "Onlayn buyurtma ko'paydi | 31 ta. O'tgan chorshanba 25 ta edi. | +150 000",
    ]);
    expect(screen.getByRole('link', { name: "To'liq hisobotni ochish" })).toHaveAttribute('href', '/reports?day=2026-12-30');
    expect(asked(calls)).toEqual({});
  });

  it('asks for the branch of the top bar and the day of the address, and that day is the title', async () => {
    scope.branchId = 2;
    const { calls } = answer({ date: '2026-12-22', base_date: '2026-12-15' });
    renderPage(<YesterdayView date="2026-12-22" />);
    expect(await screen.findByRole('heading', { level: 1, name: '22-dekabr, seshanba' })).toBeInTheDocument();
    expect(screen.queryByText('Kechagi kun')).not.toBeInTheDocument();
    expect(await screen.findByText("o'tgan seshanbaga nisbatan")).toBeInTheDocument();
    expect(asked(calls)).toEqual({ date: '2026-12-22', branch_id: '2' });
  });

  it('is still yesterday when the address names yesterday', async () => {
    answer();
    renderPage(<YesterdayView date="2026-12-30" />);
    expect(await screen.findByRole('heading', { level: 1, name: 'Kechagi kun' })).toBeInTheDocument();
  });

  it("without costs it speaks of the dishes' takings; the rest is one row; the base's date when it is farther", async () => {
    answer({ mode: 'revenue', direction: 'up', difference: '970000.00', base_date: '2026-12-16', reasons: [REASONS.online], other: '820000.00' });
    renderPage(<YesterdayView date={null} />);
    expect(await screen.findByText('Taomlar tushumi')).toBeInTheDocument();
    expect(screen.queryByText('Foyda')).not.toBeInTheDocument();
    expect(screen.getByText("970 000 so'm ko'p")).toBeInTheDocument();
    expect(screen.getByText('16-dekabr, chorshanbaga nisbatan')).toBeInTheDocument();
    const rows = within(screen.getByRole('region', { name: "Nega ko'paydi" })).getAllByRole('listitem');
    expect(rows).toHaveLength(2);
    expect(plain(rows[1]!.textContent)).toBe('Boshqa sabablar+820 000');
  });

  it.each<[string, Partial<DayStory>, string[], string[]]>([
    ['almost the same', { direction: 'same', difference: '30000.00', reasons: [], other: '30000.00' }, ["Deyarli o'zgarmadi", "o'tgan chorshanbaga nisbatan"], ['Nega', 'Boshqa sabablar']],
    ['no base day', { state: 'no_base', ...uncompared }, ["4 120 000 so'm", "Solishtirib bo'lmaydi", "sotuv bo'lmagan yoki bayram"], ['Nega', 'nisbatan']],
    ['a base day whose shift is open', { state: 'base_open', ...uncompared, base_date: '2026-12-23' }, ["4 120 000 so'm", "Solishtirib bo'lmaydi: 23-dekabr, chorshanba kunidagi smena hali yopilmagan."], ['Nega', 'nisbatan']],
    ['no reason large enough', { reasons: [], other: '-970000.00' }, ['Nega kamaydi', 'Bitta katta sabab topilmadi.'], ['Boshqa sabablar', 'mayda']],
    ['a profit of a part of the sales', { coverage_percent: '72.4' }, ['Taxminiy foyda', "Tannarxi kiritilgan taomlar bo'yicha: sotuvning 72,4 %"], ['ikkala kuni']],
    ['compared over the dishes known on both days', { coverage_percent: '99.9', compared_value: '3000000.00' }, ["Faqat retsepti o'zgarmagan taomlar solishtirildi.", 'sotuvning 99,9 %'], ['Qaytarilgan']],
    ['money given back', { refunded: '2500000.00' }, ["4 120 000 so'm", "Qaytarilgan pul ayirilmagan: 2 500 000 so'm"], []],
    ['a holiday', { holiday: true }, ["4 120 000 so'm", 'Bu kuni bayram edi.'], []],
    ['a shift still open', { state: 'open', value: null, ...uncompared }, ['Smena hali yopilmagan'], ["so'm", "To'liq"]],
    ['a day to come', { state: 'future', value: null, ...uncompared }, ['Bu kun hali kelmagan'], ["so'm", "To'liq", 'Smena']],
    ['no sales', { state: 'no_sales', value: '0.00', ...uncompared }, ["Bu kuni sotuv bo'lmagan"], ["so'm"]],
    ['a loss', { value: '-120000.00' }, ["−120 000 so'm"], []],
  ])('%s', async (_, over, shown, hidden) => {
    answer(over);
    const { container } = renderPage(<YesterdayView date={null} />);
    await screen.findByText(new RegExp(shown[0]!));
    for (const text of shown) expect(plain(container.textContent)).toContain(text);
    for (const text of hidden) expect(plain(container.textContent)).not.toContain(text);
  });

  it('says it could not load, with a way to try again', async () => {
    mockFetch({ 'GET /api/v1/owner/reports/day-story': () => json({ success: false, message: 'Server xatosi' }, 500) });
    renderPage(<YesterdayView date={null} />);
    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Qayta urinish' })).toBeInTheDocument();
  });
});

describe('the card of the first page', () => {
  it('opens the page and shows the figure and the difference', async () => {
    answer();
    renderPage(<YesterdayCard />);
    const card = await screen.findByRole('link');
    expect(card).toHaveAttribute('href', '/reports/yesterday');
    expect(plain(card.textContent)).toBe("Kechagi kun, foyda4 120 000 so'm970 000 so'm kamo'tgan chorshanbaga nisbatan");
  });

  it('calls a profit of a part of the sales an estimate', async () => {
    answer({ coverage_percent: '72.4' });
    renderPage(<YesterdayCard />);
    expect(await screen.findByRole('link')).toHaveTextContent('Kechagi kun, taxminiy foyda');
  });

  it('says the shift is open, and is not there for a day without a sale', async () => {
    answer({ state: 'open', value: null, ...uncompared });
    const open = renderPage(<YesterdayCard />);
    expect(await screen.findByRole('link')).toHaveTextContent('Kechagi kunSmena hali yopilmagan');
    open.unmount();
    answer({ state: 'no_sales', value: '0.00', ...uncompared });
    const { container } = renderPage(<YesterdayCard />);
    await vi.waitFor(() => expect(container).toBeEmptyDOMElement());
  });
});

describe('the words', () => {
  it('writes a day and the day compared with in the grammar of each language', () => {
    expect(LANGUAGES.map((language) => dayInWords('2026-12-30', language))).toEqual(['30-dekabr, chorshanba', '30 декабря, среда', 'Wednesday, December 30']);
    expect(LANGUAGES.map((language) => baseInWords('2026-12-30', '2026-12-23', language))).toEqual([
      { compared: "o'tgan chorshanbaga nisbatan", when: "O'tgan chorshanba" },
      { compared: 'по сравнению с прошлой средой', when: 'В прошлую среду' },
      { compared: 'compared with the Wednesday before', when: 'The Wednesday before' },
    ]);
    expect(LANGUAGES.map((language) => baseInWords('2026-12-29', '2026-12-15', language))).toEqual([
      { compared: '15-dekabr, seshanbaga nisbatan', when: '15-dekabr, seshanba kuni' },
      { compared: 'по сравнению со вторником, 15 декабря', when: 'Во вторник, 15 декабря,' },
      { compared: 'compared with Tuesday, December 15', when: 'On Tuesday, December 15,' },
    ]);
  });

  it.each<[StoryReason, string, string, string]>([
    [REASONS.soldOut, "Lag'mon erta tugadi: 14:10 dan keyin sotilmagan. O'tgan chorshanba shu soatdan keyin 22 ta sotilgan.", "Lag'mon: закончилось рано: После 14:10 не продавалось. В прошлую среду после этого часа продано 22 шт.", "Lag'mon ran out early: Not sold after 14:10. The Wednesday before it sold 22 after that hour."],
    [reason({ kind: 'taken_off', amount: '-90000.00', name: 'Manti', branch: 'Chilonzor', at: '15:00', base_quantity: '1', unit: 'piece' }), "Manti (Chilonzor) sotuvdan olindi: 15:00 dan keyin sotilmagan. O'tgan chorshanba shu soatdan keyin 1 ta sotilgan.", 'Manti (Chilonzor): сняли с продажи: После 15:00 не продавалось. В прошлую среду после этого часа продано 1 шт.', 'Manti (Chilonzor) was taken off sale: Not sold after 15:00. The Wednesday before it sold 1 after that hour.'],
    [reason({ kind: 'not_on_sale', amount: '-90000.00', name: 'Manti', base_quantity: '22', unit: 'piece' }), "Manti sotuvda bo'lmadi: Kun bo'yi buyurtma qilib bo'lmagan. O'tgan chorshanba 22 ta sotilgan.", 'Manti: не было в продаже: Весь день нельзя было заказать. В прошлую среду продано 22 шт.', 'Manti was not on sale: It could not be ordered all day. The Wednesday before it sold 22.'],
    [reason({ kind: 'branch_closed', amount: '-900000.00', name: 'Chilonzor filiali' }), "Chilonzor filiali: sotuv bo'lmadi: O'tgan chorshanba bu filialda sotuv bo'lgan.", 'Chilonzor filiali: продаж не было: В прошлую среду в этом филиале продажи были.', 'Chilonzor filiali: no sales: The Wednesday before this branch had sales.'],
    [reason({ kind: 'branch_opened', amount: '900000.00', name: 'Chilonzor filiali' }), "Chilonzor filiali: sotuv qo'shildi: O'tgan chorshanba bu filialda sotuv bo'lmagan.", 'Chilonzor filiali: добавились продажи: В прошлую среду в этом филиале продаж не было.', 'Chilonzor filiali: sales added: The Wednesday before this branch had no sales.'],
    [reason({ kind: 'dish_quantity', amount: '90000.00', name: 'Shashlik', quantity: '1.5', base_quantity: '0', unit: 'kg' }), "Shashlik ko'p sotildi: 1,5 kg sotilgan. O'tgan chorshanba sotilmagan.", 'Shashlik: продано больше: Продано 1,5 кг. В прошлую среду не продавалось.', 'Shashlik sold more: 1.5 kg sold. The Wednesday before none were sold.'],
    [REASONS.discount, "Chegirma ko'p berildi: 346 800 so'm berilgan. O'tgan safar 50 000 so'm edi.", 'Скидок дали больше: Дали 346 800 сум. В прошлый раз: 50 000 сум.', 'More discounts were given: 346,800 UZS given. Last time: 50,000 UZS.'],
    [reason({ kind: 'discount', amount: '90000.00', price: '0.00', base_price: '90000.00' }), "Chegirma kam berildi: Bu kuni chegirma bo'lmagan. O'tgan safar 90 000 so'm edi.", 'Скидок дали меньше: В этот день скидок не было. В прошлый раз: 90 000 сум.', 'Fewer discounts were given: No discounts on this day. Last time: 90,000 UZS.'],
    [reason({ kind: 'discount', amount: '-90000.00', price: '90000.00', base_price: '0.00' }), "Chegirma ko'p berildi: 90 000 so'm berilgan. O'tgan safar chegirma bo'lmagan.", 'Скидок дали больше: Дали 90 000 сум. В прошлый раз скидок не было.', 'More discounts were given: 90,000 UZS given. Last time there were none.'],
    [reason({ kind: 'additions', amount: '80000.00', price: '130000.00', base_price: '50000.00' }), "Qo'shimchalar foydasi ko'paydi: Bu kuni 130 000 so'm bo'lgan. O'tgan safar 50 000 so'm edi.", 'Прибыль с добавок выросла: В этот день: 130 000 сум. В прошлый раз: 50 000 сум.', 'Profit from additions went up: On this day: 130,000 UZS. Last time: 50,000 UZS.'],
    [reason({ kind: 'menu_price', amount: '120000.00', name: 'Manti', quantity: '40', unit: 'piece', price: '38000.00', base_price: '35000.00' }), "Manti narxi oshdi: 35 000 dan 38 000 so'mga chiqqan. Shundan keyin bu kuni 40 ta sotilgan.", 'Manti: цена выросла: Была 35 000, стала 38 000 сум. После этого за день продано 40 шт.', 'Manti price went up: From 35,000 to 38,000 UZS. After that 40 sold on this day.'],
    [REASONS.meat, "Go'sht qimmatlashdi: Kilosi 95 000 dan 102 000 so'mga chiqqan, 34 kg ishlatilgan.", "Go'sht: стало дороже: Цена за килограмм была 95 000, стала 102 000 сум, ушло 34 кг.", "Go'sht got dearer: A kilogram went from 95,000 to 102,000 UZS, 34 kg used."],
    [reason({ kind: 'ingredient_price', amount: '12000.00', name: 'Salfetka', quantity: '4000', unit: 'piece', price: '12.10', base_price: '12.40' }), "Salfetka arzonlashdi: Donasi 12,4 dan 12,1 so'mga tushgan, 4 000 ta ishlatilgan.", 'Salfetka: стало дешевле: Цена за штуку была 12,4, стала 12,1 сум, ушло 4 000 шт.', 'Salfetka got cheaper: One piece went from 12.4 to 12.1 UZS, 4,000 used.'],
    [reason({ kind: 'dish_cost', amount: '-60000.00' }), "Taomlar tannarxi oshdi: Shuncha taomga o'tgan safardagidan ko'proq masalliq puli ketgan.", 'Себестоимость блюд выросла: На столько же блюд ушло больше денег за продукты, чем в прошлый раз.', 'Dishes cost more to make: The same dishes took more money for ingredients than last time.'],
    [reason({ kind: 'channel_orders', amount: '-90000.00', channel: 'hall', count: 1, base_count: 55 }), "Zalda buyurtma kamaydi: 1 ta. O'tgan chorshanba 55 ta edi.", 'Заказов в зале стало меньше: Заказов: 1. В прошлую среду было 55.', 'Dine-in orders went down: Orders: 1. The Wednesday before it was 55.'],
    [reason({ kind: 'channel_orders', amount: '90000.00', channel: 'takeaway', count: 4, base_count: 0 }), "Olib ketish ko'paydi: 4 ta. O'tgan chorshanba bunday buyurtma bo'lmagan.", 'Заказов навынос стало больше: Заказов: 4. В прошлую среду таких заказов не было.', 'Takeaway orders went up: Orders: 4. The Wednesday before there were no such orders.'],
    [reason({ kind: 'average_bill', amount: '1000000.00', channel: 'hall', count: 25, price: '80000.00', base_price: '40000.00' }), "Zalda o'rtacha chek kattalashdi: 40 000 dan 80 000 so'mga chiqqan, 25 ta buyurtma bo'lgan.", 'Средний чек в зале вырос: Был 40 000, стал 80 000 сум, заказов: 25.', 'Dine-in average bill went up: From 40,000 to 80,000 UZS, orders: 25.'],
    [reason({ kind: 'sold_at_loss', amount: '150000.00', name: 'Steyk', quantity: '5', base_quantity: '20', unit: 'piece', price: '10000.00' }), "Zarar keltiradigan Steyk kam sotildi: Har biri 10 000 so'm zarar keltiradi. 20 ta edi, 5 ta sotildi.", 'Убыточное блюдо Steyk: продано меньше: Каждая штука приносит убыток 10 000 сум. Было 20 шт., продано 5 шт.', 'Loss-making Steyk sold less: Each one loses 10,000 UZS. It was 20, now 5 sold.'],
    [reason({ kind: 'sold_at_loss', amount: '-90000.00', name: 'Osh', channel: 'hall', branch: 'Chilonzor', quantity: '1.5', base_quantity: '0', unit: 'kg', price: '60000.00' }), "Zarar keltiradigan Osh (Zalda, Chilonzor) ko'p sotildi: Har kilosi 60 000 so'm zarar keltiradi. Oldin sotilmagan edi, 1,5 kg sotildi.", 'Убыточное блюдо Osh (в зале, Chilonzor): продано больше: Каждый килограмм приносит убыток 60 000 сум. Раньше не продавалось, продано 1,5 кг.', 'Loss-making Osh (Dine-in, Chilonzor) sold more: Each kilogram loses 60,000 UZS. None were sold before, now 1.5 kg sold.'],
    [reason({ kind: 'sold_at_loss', amount: '200000.00', name: 'Steyk', quantity: '0', base_quantity: '20', unit: 'piece', price: '10000.00' }), "Zarar keltiradigan Steyk kam sotildi: Har biri 10 000 so'm zarar keltiradi. 20 ta edi, bu kuni sotilmadi.", 'Убыточное блюдо Steyk: продано меньше: Каждая штука приносит убыток 10 000 сум. Было 20 шт., в этот день не продавалось.', 'Loss-making Steyk sold less: Each one loses 10,000 UZS. It was 20, none sold on this day.'],
  ])('%#: a reason in three languages', (given, ...expected) => {
    const said = LANGUAGES.map((language) => {
      const { title, text } = reasonWords(given, story, language, createTranslator(language));
      return plain(`${title}: ${text}`);
    });
    expect(said).toEqual(expected);
  });

  it('takes only a real day from the address', () => {
    expect([askedDay('2026-12-30'), askedDay('2026-02-31'), askedDay('kecha'), askedDay(['2026-12-30']), askedDay(undefined)]).toEqual(['2026-12-30', null, null, null, null]);
  });
});
