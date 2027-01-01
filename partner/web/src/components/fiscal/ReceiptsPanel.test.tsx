import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import type { Language } from '@/i18n';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { ok, ownerAnswer, POS_OWNER, signIn } from '../pos/testSupport';
import { FiscalView } from './FiscalView';

// The ways out of a refused fiscal receipt (config fiscal.refused_ways_out): the receipts carry `failure_kind`, `may_be_registered`,
// `can_rebuild` and `revisions`. Without them the screen is as before (FiscalView.test.tsx).

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
vi.mock('next/link', () => ({ default: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => <a href={href} {...rest}>{children}</a> }));

beforeEach(signIn);
afterEach(() => setSession(null));

const OWNER = [...POS_OWNER, 'pos.refund'];
const BAD = '10202001001000000';
const GOOD = '10202001002000000';
const REFUSAL = `Sinov provayderi chekni rad etdi: 1-qator "Osh", MXIK ${BAD} noto'g'ri`;

const line = (over: Record<string, unknown> = {}) => ({ name: 'Osh', mxik_code: BAD, package_code: null, unit: 'dona', quantity: '2.000', unit_price: '35000.00', amount: '70000.00', vat_rate: '12', vat_amount: '7500.00', no_vat: false, commissioner_tin: null, marking_code: null, ...over });
const service = (over: Record<string, unknown> = {}) => line({ name: 'Xizmat haqi', mxik_code: '10305001001000000', quantity: '1.000', unit_price: '7000.00', amount: '7000.00', vat_amount: '750.00', ...over });

const receipt = (over: Record<string, unknown> = {}) => ({
  uuid: 'r1',
  type: 'sale',
  status: 'failed',
  payment_form: 'card',
  driver: 'sandbox',
  provider: 'sandbox',
  non_fiscal: false,
  tax_regime: 'vat',
  total: '77000.00',
  vat_total: '8250.00',
  fiscal_sign: null,
  receipt_number: null,
  qr_url: null,
  terminal_id: null,
  error: REFUSAL,
  attempts: 1,
  next_attempt_at: null,
  issued_at: null,
  created_at: '2026-10-21T10:00:00+05:00',
  branch_id: 1,
  device_id: 1,
  subject_type: 'order_bill',
  subject_id: 4,
  original_receipt_uuid: null,
  lines: [line(), service()],
  payments: [{ form: 'card', amount: '77000.00', prepayment: false, credit: false, card_type: 'uzcard', transaction_id: null }],
  tender_marks: [],
  failure_kind: 'refused',
  may_be_registered: false,
  can_rebuild: true,
  revisions: [],
  ...over,
});
const issued = (over: Record<string, unknown> = {}) => receipt({ status: 'issued', error: null, failure_kind: null, can_rebuild: false, ...over });

const mark = (over: Record<string, unknown> = {}) => ({
  terminal: 'EP000222',
  number: '4217',
  issued_at: '2026-10-21T10:30:00+05:00',
  sign: '998877',
  reason: "Internet yo'q edi",
  has_photo: false,
  may_be_registered: false,
  marked_by: { id: 3, name: 'Aziza' },
  approved_by: null,
  by_rizqim: false,
  created_at: '2026-10-21T12:00:00+05:00',
  ...over,
});
const marked = (over: Record<string, unknown> = {}) => issued({ driver: 'external', provider: 'manual', terminal_id: 'EP000222', receipt_number: '4217', manual_mark: mark(over) });

const preview = (over: Record<string, unknown> = {}) => ({
  receipt: receipt(),
  can_rebuild: true,
  blocked_reason: null,
  blocked_message: null,
  tax_regime: { stored: 'vat', current: 'vat' },
  total: '77000.00',
  vat_total: { old: '8250.00', new: '8250.00' },
  current_regime_vat_total: null,
  old_lines: [line(), service()],
  new_lines: [{ ...line({ mxik_code: GOOD }), product_id: 7 }, { ...service(), product_id: null }],
  ...over,
});
const blocked = (reason: string, message = 'Server matni.') => preview({ can_rebuild: false, blocked_reason: reason, blocked_message: message, new_lines: null, vat_total: { old: '8250.00', new: null } });
const refuse = (status: number, reason: string, message = 'Server matni.', data: Record<string, unknown> = {}) => json({ success: false, message, data: { reason, ...data } }, status);
const page = (rows: unknown[]) => ok({ data: rows, current_page: 1, last_page: 1, per_page: 25, total: rows.length, from: 1, to: rows.length });

const RETRY = 'POST /api/v1/owner/fiscal/receipts/r1/retry';
const PREVIEW = 'GET /api/v1/owner/fiscal/receipts/r1/rebuild-preview';
const PHOTO = 'GET /api/v1/owner/fiscal/receipts/r1/manual/photo';
const MARK = 'POST /api/v1/owner/fiscal/receipts/r1/manual';

// Opens the receipt `state` describes; `routes` may change it
async function openReceipt(state: { now: unknown }, routes: Parameters<typeof mockFetch>[0] = {}, keys = OWNER, language: Language = 'uz') {
  const { calls } = mockFetch({
    'GET /api/v1/me/permissions': () => ownerAnswer(keys),
    'GET /api/v1/owner/fiscal/readiness': () => ok({ enabled: true, tin_set: true, tax_regime: 'vat', products_missing_mxik: [], charges_missing_mxik: [] }),
    'GET /api/v1/owner/fiscal/ofd-marketplace': () => ok({ available: false, card: null }),
    'GET /api/v1/owner/products': () => json({ success: true, data: [] }),
    'GET /api/v1/owner/fiscal/settings': () => json({ success: false, message: 'yo‘q' }, 500),
    'GET /api/v1/owner/fiscal/receipts': () => page([state.now]),
    'GET /api/v1/owner/fiscal/receipts/r1': () => ok(state.now),
    ...routes,
  });
  const typing = userEvent.setup();
  renderPage(<FiscalView />, language);
  await typing.click(await screen.findByRole('tab', { name: { uz: 'Fiskal cheklar', ru: /чеки/i, en: /receipts/i }[language] }));
  await typing.click((await within(await screen.findByRole('table')).findAllByRole('button'))[0]!);
  const dialog = within(await screen.findByRole('dialog'));
  await dialog.findAllByText('Osh');
  return { calls, typing, dialog, posts: () => calls.filter((call) => call.method === 'POST') };
}

describe('what happened, in plain words', () => {
  it.each([
    ['refused', { failure_kind: 'refused' }, `Chek rad etildi: ${REFUSAL}`],
    ['no answer', { status: 'pending', failure_kind: 'unanswered', error: 'timeout', can_rebuild: false }, "Fiskal xizmatdan hali javob yo'q."],
    ['never sent', { failure_kind: 'internal', error: 'Drayver sozlanmagan' }, 'Chek yuborilmadi: Drayver sozlanmagan'],
    ['refused without a reason', { failure_kind: 'refused', error: null }, 'Chek rad etildi: sababi aytilmagan'],
    ['not written down then', { failure_kind: null, error: 'Eski xato' }, 'Xato sababi: Eski xato'],
  ])('%s', async (_name, over, text) => {
    const { dialog } = await openReceipt({ now: receipt(over) });
    const said = dialog.getByRole('alert');
    expect(said).toHaveTextContent(text);
    expect(said).toHaveTextContent("Pul olingan: mijozdan qayta so'ramang.");
    expect(dialog.queryByText(/allaqachon tushgan bo'lishi mumkin/)).not.toBeInTheDocument();
  });

  it('warns that the receipt may already be registered', async () => {
    const { dialog } = await openReceipt({ now: receipt({ status: 'pending', failure_kind: 'unanswered', may_be_registered: true, can_rebuild: false }) });
    expect(dialog.getByRole('note')).toHaveTextContent("Bu chek soliqqa allaqachon tushgan bo'lishi mumkin");
  });

  it('says that a withdrawn receipt is never sent, and offers nothing', async () => {
    const { dialog } = await openReceipt({ now: receipt({ status: 'withdrawn', can_rebuild: false }) });
    expect(dialog.getByText('Chek chiqmasdan qaytarilgan')).toBeInTheDocument();
    expect(dialog.getByRole('note')).toHaveTextContent("Sotuv puli to'liq qaytarilgan");
    expect(dialog.queryByRole('button', { name: 'Qayta yuborish' })).not.toBeInTheDocument();
    expect(dialog.queryByRole('button', { name: 'Chek boshqa kassada chiqarilgan' })).not.toBeInTheDocument();
  });

  it('shows a receipt marked by hand as such', async () => {
    const { dialog } = await openReceipt({ now: issued({ driver: 'external', provider: 'manual', terminal_id: 'EP1', receipt_number: '42' }) });
    expect(dialog.getByText("Qo'lda belgilangan")).toBeInTheDocument();
    expect(dialog.getByRole('note')).toHaveTextContent('Rizqim uni soliqqa yubormaydi.');
    expect(screen.getAllByText("Qo'lda belgilangan")).toHaveLength(2);
  });

  it('keeps what was sent before, with its reason and who replaced it', async () => {
    const { dialog } = await openReceipt({
      now: issued({
        revisions: [
          { revision: 0, lines: [line()], vat_total: '7500.00', tax_regime: 'vat', driver: 'sandbox', failure_kind: 'refused', error: REFUSAL, attempts: 2, replaced_by: { id: 3, name: 'Aziza' }, replaced_at: '2026-10-21T11:00:00+05:00' },
          { revision: 1, lines: [line({ name: 'Osh 2' })], vat_total: '7500.00', tax_regime: 'vat', driver: 'sandbox', failure_kind: null, error: null, attempts: 1, replaced_by: null, replaced_at: '2026-10-21T12:00:00+05:00' },
          { revision: 2, lines: [line()], vat_total: '7500.00', tax_regime: 'vat', driver: 'sandbox', failure_kind: null, error: null, attempts: 1, replaced_by: null, by_rizqim: true, replaced_at: '2026-10-21T13:00:00+05:00' },
        ],
      }),
    });
    const history = within(dialog.getByRole('region', { name: 'Avvalgi yuborishlar' }));
    expect(history.getByText("1-ma'lumot")).toBeInTheDocument();
    expect(history.getByText('Rad etilgan')).toBeInTheDocument();
    expect(history.getByText(/^Almashtirilgan: .*, Aziza$/)).toBeInTheDocument();
    expect(history.getByText(/^Almashtirilgan: .*, RIZQIM$/)).toBeInTheDocument();
    expect(history.getByText(REFUSAL)).toBeInTheDocument();
    expect(history.getByText('Osh 2')).toBeInTheDocument();
  });

  it('offers the withdrawn filter only for receipts that carry the ways out', async () => {
    const { calls, typing } = await openReceipt({ now: receipt() });
    await typing.click(screen.getAllByRole('button', { name: 'Yopish' }).at(-1)!);
    await typing.selectOptions(screen.getByLabelText('Holati'), 'withdrawn');
    await waitFor(() => expect(calls.some((call) => new URL(call.url).searchParams.get('status') === 'withdrawn')).toBe(true));
  });

  it('does not offer it, nor any way out, while the server sends none', async () => {
    const old = Object.fromEntries(Object.entries(receipt()).filter(([key]) => !['failure_kind', 'may_be_registered', 'can_rebuild', 'revisions'].includes(key)));
    const { dialog } = await openReceipt({ now: old });
    expect(dialog.queryByRole('button', { name: 'Chek boshqa kassada chiqarilgan' })).not.toBeInTheDocument();
    expect(dialog.queryByText(/Pul olingan/)).not.toBeInTheDocument();
    expect(within(screen.getByLabelText('Holati')).queryByRole('option', { name: 'Chek chiqmasdan qaytarilgan' })).not.toBeInTheDocument();
  });

  it.each([
    ['ru', 'Чек отклонён:', 'Отправить повторно', 'Чек выдан на другой кассе'],
    ['en', 'The receipt was refused:', 'Send again', 'The receipt was made on another till'],
  ] as const)('speaks %s', async (language, said, again, elsewhere) => {
    const { dialog } = await openReceipt({ now: receipt() }, {}, OWNER, language);
    expect(dialog.getByRole('alert')).toHaveTextContent(said);
    expect(dialog.getByRole('button', { name: again })).toBeInTheDocument();
    expect(dialog.getByRole('button', { name: elsewhere })).toBeInTheDocument();
  });
});

describe('what a person may do', () => {
  it('a manager who may refund marks by hand but does not send', async () => {
    const { dialog } = await openReceipt({ now: receipt() }, {}, ['menu.view', 'reports.view', 'pos.refund']);
    expect(dialog.queryByRole('button', { name: 'Qayta yuborish' })).not.toBeInTheDocument();
    expect(dialog.getByText("Qayta yuborishni faqat restoran egasi bajaradi.")).toBeInTheDocument();
    expect(dialog.getByRole('button', { name: 'Chek boshqa kassada chiqarilgan' })).toBeInTheDocument();
  });

  it('someone who only reads the reports sees the facts alone', async () => {
    const { dialog } = await openReceipt({ now: receipt() }, {}, ['menu.view', 'reports.view']);
    expect(dialog.getByRole('alert')).toHaveTextContent('Chek rad etildi');
    expect(dialog.queryByRole('button', { name: 'Qayta yuborish' })).not.toBeInTheDocument();
    expect(dialog.queryByRole('button', { name: 'Chek boshqa kassada chiqarilgan' })).not.toBeInTheDocument();
  });

  it('a Payme/Click receipt is not marked by hand', async () => {
    const { dialog } = await openReceipt({ now: receipt({ driver: 'external', provider: 'payme' }) });
    expect(dialog.queryByRole('button', { name: 'Chek boshqa kassada chiqarilgan' })).not.toBeInTheDocument();
  });
});

describe('Tuzatib qayta yuborish', () => {
  const toPreview = async (state: { now: unknown }, routes: Parameters<typeof mockFetch>[0], keys = OWNER) => {
    const opened = await openReceipt(state, routes, keys);
    await opened.typing.click(opened.dialog.getByRole('button', { name: 'Qayta yuborish' }));
    await opened.dialog.findByRole('heading', { name: 'Tuzatib qayta yuborish' });
    await waitFor(() => expect(opened.dialog.queryByRole('status')).not.toBeInTheDocument());
    return opened;
  };

  it('shows the old and the new side by side, the wrong line and its dish, and sends on the yes', async () => {
    const state = { now: receipt() as unknown };
    const { dialog, typing, posts } = await toPreview(state, {
      [PREVIEW]: () => ok(preview({ vat_total: { old: '8250.00', new: '8000.00' } })),
      [RETRY]: () => ok((state.now = issued())),
    });
    expect(posts()).toHaveLength(0);
    const [osh, fee] = within(dialog.getByRole('region', { name: 'Chek qatorlari' })).getAllByRole('listitem');
    expect(within(osh!).getByText("Xato shu qatorda")).toBeInTheDocument();
    const code = within(osh!).getByLabelText('MXIK');
    expect(within(code).getAllByRole('definition').map((cell) => cell.textContent)).toEqual([BAD, GOOD]);
    expect(within(osh!).getByRole('link', { name: 'Osh: MXIKni tuzatish (yangi oynada)' })).toHaveAttribute('href', '/menu/7');
    expect(within(fee!).getByText("O'zgarmagan")).toBeInTheDocument();
    expect(within(fee!).queryByRole('button')).not.toBeInTheDocument();
    expect(dialog.getByText(/Summa o'zgarmaydi: 77\D?000/)).toBeInTheDocument();
    await typing.click(dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' }));
    expect(await dialog.findByText("Chek ro'yxatdan o'tdi.")).toBeInTheDocument();
    expect(await posts()[0]!.text()).toBe('');
    expect(dialog.queryByRole('button', { name: 'Qayta yuborish' })).not.toBeInTheDocument();
  });

  it('says that nothing changed, and reads the menu anew after the code was put right', async () => {
    let code = BAD;
    const { dialog, typing } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(preview({ new_lines: [{ ...line({ mxik_code: code }), product_id: 7 }, { ...service(), product_id: null }] })) });
    expect(dialog.getByText(/Chek ma'lumoti o'zgarmagan/)).toBeInTheDocument();
    code = GOOD;
    await typing.click(dialog.getByRole('button', { name: "Ma'lumotni yangilash" }));
    expect(await dialog.findByText(GOOD)).toBeInTheDocument();
    expect(dialog.queryByText(/Chek ma'lumoti o'zgarmagan/)).not.toBeInTheDocument();
  });

  it('gives the server\'s words when the old lines went because the new ones could not be made', async () => {
    const said = "Chek hali ro'yxatdan o'tmadi: Soliq tizimi rad etdi. \"Osh\" uchun MXIK kodi yo'q.";
    const { dialog, typing } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(blocked('mxik_missing')), [RETRY]: () => json({ success: true, message: said, data: receipt({ attempts: 2 }) }) });
    await typing.click(dialog.getByRole('button', { name: 'Qayta yuborish' }));
    await waitFor(() => expect(dialog.getAllByRole('status').some((status) => status.textContent === said)).toBe(true));
  });

  it.each([
    ['not_rebuildable', /^Bunday chek \(bo'nak, vaucher yoki nasiya to'lovi\) qayta tuzilmaydi: u avvalgi ma'lumoti bilan yuboriladi\.$/],
    ['only_unanswered', /^Fiskal xizmat bu chekni rad etmagan, faqat javob bermagan: u avvalgi ma'lumoti bilan qayta yuboriladi\.$/],
  ])('sends a receipt that is not made anew as it is, without a warning: %s', async (reason, text) => {
    const { dialog, typing, posts } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(blocked(reason)), [RETRY]: () => ok(issued()) });
    expect(dialog.getByRole('note')).toHaveTextContent(text);
    await typing.click(dialog.getByRole('button', { name: 'Qayta yuborish' }));
    expect(await dialog.findByText("Chek ro'yxatdan o'tdi.")).toBeInTheDocument();
    expect(posts()).toHaveLength(1);
  });

  it('tells when the receipt went out and was refused again', async () => {
    const { dialog, typing } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(preview()), [RETRY]: () => json({ success: true, message: '', data: receipt({ attempts: 2 }) }) });
    await typing.click(dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' }));
    expect(await dialog.findByText("Chek qayta yuborildi, lekin hali ro'yxatdan o'tmadi.")).toBeInTheDocument();
    expect(dialog.getByRole('alert')).toHaveTextContent('Chek rad etildi');
  });

  it('leads to the tax settings for a service whose code is wrong', async () => {
    const state = { now: receipt({ error: 'MXIK 10305001001000000 topilmadi' }) };
    const { dialog, typing } = await toPreview(state, { [PREVIEW]: () => ok(preview()) });
    expect(dialog.queryByRole('link')).not.toBeInTheDocument();
    await typing.click(dialog.getByRole('button', { name: 'Soliq sozlamalari' }));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('tab', { selected: true })).toHaveAttribute('id', 'fiscal-tab-settings');
  });

  it('does not link to the menu for someone who may not change it', async () => {
    const { dialog } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(preview()) }, OWNER.filter((key) => key !== 'menu.manage'));
    expect(dialog.queryByRole('link')).not.toBeInTheDocument();
  });

  it('shows both lists when the lines do not pair', async () => {
    const lines = [{ ...line({ name: 'Set A', amount: '40000.00' }), product_id: 7 }, { ...line({ name: 'Set B', amount: '30000.00' }), product_id: 8 }, { ...service(), product_id: null }];
    const { dialog } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(preview({ new_lines: lines })) });
    expect(within(dialog.getByRole('region', { name: 'Eski' })).getAllByRole('listitem')).toHaveLength(2);
    expect(within(dialog.getByRole('region', { name: 'Yangi' })).getAllByRole('listitem')).toHaveLength(3);
  });

  const CHANGED = { tax_regime: { stored: 'vat', current: 'turnover' }, vat_total: { old: '8250.00', new: '8200.00' }, current_regime_vat_total: '0.00' };

  it('keeps the regime of the sale\'s day when it has changed since, with both VAT sums in sight', async () => {
    const { dialog, typing, posts } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(preview(CHANGED)), [RETRY]: () => ok(issued()) });
    expect(dialog.getByText("Soliq rejimi sotuvdan keyin o'zgargan.")).toBeInTheDocument();
    const ofSale = dialog.getByRole('radio', { name: /^Sotuv kunidagi rejim bilan/ });
    expect(ofSale).toBeChecked();
    expect(ofSale.closest('label')).toHaveTextContent(/QQS jami: 8\D?200/);
    expect(dialog.getByRole('radio', { name: /^Bugungi rejim bilan/ }).closest('label')).toHaveTextContent(/QQS jami: 0 so'm/);
    await typing.click(dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' }));
    await waitFor(() => expect(posts()).toHaveLength(1));
    expect(await posts()[0]!.text()).toBe('');
  });

  it('sends under today\'s regime only when that was chosen', async () => {
    const { dialog, typing, posts } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(preview(CHANGED)), [RETRY]: () => ok(issued()) });
    await typing.click(dialog.getByRole('radio', { name: /^Bugungi rejim bilan/ }));
    expect(within(dialog.getByLabelText('QQS jami')).getAllByRole('definition').at(-1)).toHaveTextContent("0 so'm");
    await typing.click(dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' }));
    await waitFor(() => expect(posts()).toHaveLength(1));
    expect(await posts()[0]!.json()).toEqual({ accept_regime_change: true });
  });

  it('offers no regime when the server names no VAT of today\'s (a refund)', async () => {
    const { dialog } = await toPreview({ now: receipt({ type: 'refund' }) }, { [PREVIEW]: () => ok(preview({ ...CHANGED, current_regime_vat_total: null })) });
    expect(dialog.queryByRole('radio')).not.toBeInTheDocument();
  });

  it('leaves only today\'s regime when the server refuses the other (409 tax_regime_changed)', async () => {
    let asked = 0;
    const { dialog, typing, posts } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(preview()), [RETRY]: () => (asked++ === 0 ? refuse(409, 'tax_regime_changed', 'x', { stored: 'vat', current: 'turnover' }) : ok(receipt())) });
    await typing.click(dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' }));
    expect(await dialog.findByText(/^Chek yuborilmadi: sotuvdan keyin soliq rejimi o'zgargan\./)).toBeInTheDocument();
    expect(dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' })).toBeDisabled();
    await typing.click(dialog.getByRole('radio', { name: /^Bugungi rejim bilan/ }));
    await typing.click(dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' }));
    await waitFor(() => expect(posts()).toHaveLength(2));
    expect(await posts()[1]!.json()).toEqual({ accept_regime_change: true });
  });

  it.each([
    ['receipt_busy', 'Chek hozir yuborilmoqda.', false],
    ['may_be_registered', 'Chek soliqqa tushgan-tushmagani aniq emas', true],
    ['already_issued', "Chek allaqachon ro'yxatdan o'tgan", false],
    ['receipt_withdrawn', 'uning cheki endi yuborilmaydi', false],
    ['platform_receipt', 'Bu chekni RIZQIM chiqaradi', false],
    ['sale_changed', 'summa, miqdor yoki narx boshqacha chiqdi', true],
    ['mxik_missing', "MXIK kodi yo'q. Avval kodni kiriting. Server matni.", true],
    ['invalid_document', "Chek ma'lumotida xato bor, shuning uchun yuborib bo'lmaydi. Server matni.", true],
    ['original_receipt_invalid', "avval sotuvning o'z cheki ro'yxatdan o'tishi kerak. Server matni.", true],
    ['something_new', 'Server matni.', true],
  ])('says why there is no preview: %s', async (reason, text, sendable) => {
    const { dialog } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(blocked(reason)) });
    expect(dialog.getByRole('note')).toHaveTextContent(text);
    expect(dialog.queryAllByRole('button', { name: 'Qayta yuborish' })).toHaveLength(sendable ? 1 : 0);
  });

  it('leads to the list of codes when one is missing', async () => {
    const { dialog, typing } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(blocked('mxik_missing')) });
    await typing.click(dialog.getByRole('button', { name: "MXIK kodlarini to'ldirish" }));
    expect(screen.getByRole('tab', { selected: true })).toHaveAttribute('id', 'fiscal-tab-readiness');
  });

  it('a preview that does not load does not stop the sending', async () => {
    const { dialog, typing, posts } = await toPreview({ now: receipt() }, { [PREVIEW]: () => json({}, 500), [RETRY]: () => ok(issued()) });
    expect(dialog.getByText("Yangi ma'lumotni ko'rsatib bo'lmadi")).toBeInTheDocument();
    await typing.click(dialog.getByRole('button', { name: 'Qayta yuborish' }));
    await waitFor(() => expect(posts()).toHaveLength(1));
  });

  it.each([
    [409, 'receipt_busy', 'Chek hozir yuborilmoqda.'],
    [409, 'may_be_registered', 'Chek soliqqa tushgan-tushmagani aniq emas'],
    [422, 'already_issued', "Chek allaqachon ro'yxatdan o'tgan"],
    [422, 'receipt_withdrawn', 'uning cheki endi yuborilmaydi'],
    [409, 'platform_receipt', 'Bu chekni RIZQIM chiqaradi'],
    [409, 'sale_changed', 'Schyot summasi chekdagi summaga teng emas, shuning uchun chek yuborilmadi.'],
    [422, 'original_receipt_invalid', "avval sotuvning o'z cheki ro'yxatdan o'tishi kerak. Server matni."],
    [422, 'mxik_missing', "MXIK kodi yo'q. Avval kodni kiriting. Server matni."],
    [422, 'invalid_document', "yuborib bo'lmaydi. Server matni."],
    [422, 'idempotency_conflict', 'turi yoki summasi boshqa chek bor'],
    [501, 'not_implemented', 'Bu amal hali tayyor emas.'],
    [404, 'x', 'Chek topilmadi yoki bu amal hozircha yoqilmagan.'],
    [500, 'x', 'Javob kelmadi. Chek holatini tekshiring'],
  ])('a refusal of the sending has its own sentence: %i %s', async (status, reason, text) => {
    const { dialog, typing } = await toPreview({ now: receipt() }, { [PREVIEW]: () => ok(preview()), [RETRY]: () => refuse(status, reason) });
    await typing.click(dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' }));
    await waitFor(() => expect(dialog.getAllByRole('alert').some((said) => said.textContent?.includes(text))).toBe(true));
  });

  it('sends a receipt that is still waiting without a preview', async () => {
    const { dialog, typing, posts } = await openReceipt({ now: receipt({ status: 'pending', failure_kind: 'unanswered', can_rebuild: false }) }, { [RETRY]: () => ok(issued()) });
    await typing.click(dialog.getByRole('button', { name: 'Qayta yuborish' }));
    expect(await dialog.findByText("Chek ro'yxatdan o'tdi.")).toBeInTheDocument();
    expect(posts()).toHaveLength(1);
  });
});

describe('the receipt of the other till', () => {
  const picture = () => new Response(new Uint8Array([255, 216, 255]), { status: 200, headers: { 'Content-Type': 'image/jpeg' } });
  const revoked = vi.fn();
  beforeEach(() => {
    revoked.mockClear();
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:chek'), revokeObjectURL: revoked }));
  });

  it('says what the paper says, who wrote it and who agreed, each once', async () => {
    const { dialog } = await openReceipt({ now: marked({ approved_by: { id: 1, name: 'Bobur' }, may_be_registered: true }) });
    const facts = dialog.getByRole('region', { name: 'Boshqa kassadagi chek' });
    for (const text of ['EP000222', '4217', '998877', "Internet yo'q edi", 'Aziza', 'Bobur']) expect(facts).toHaveTextContent(text);
    expect(dialog.getAllByText('EP000222')).toHaveLength(1);
    expect(within(facts).getByRole('note')).toHaveTextContent('Unda summa ikki marta hisoblangan.');
    expect(dialog.queryByRole('img')).not.toBeInTheDocument();
  });

  it('names the RIZQIM team when it marked the receipt', async () => {
    const { dialog } = await openReceipt({ now: marked({ by_rizqim: true, marked_by: null }) });
    expect(dialog.getByRole('region', { name: 'Boshqa kassadagi chek' })).toHaveTextContent('RIZQIM jamoasi');
  });

  it('shows the photo, says when it cannot be drawn, and lets its URL go', async () => {
    const { dialog, calls } = await openReceipt({ now: marked({ has_photo: true }) }, { [PHOTO]: picture });
    const photo = await dialog.findByRole('img', { name: 'Chek rasmi' });
    expect(photo).toHaveAttribute('src', 'blob:chek');
    expect(calls.find((call) => call.url.endsWith('/manual/photo'))!.headers.get('Authorization')).toMatch(/^Bearer /);
    fireEvent.error(photo);
    expect(dialog.getByRole('alert')).toHaveTextContent("Chek rasmini ko'rsatib bo'lmadi");
    cleanup();
    expect(revoked).toHaveBeenCalledWith('blob:chek');
  });

  it('says that the photo did not load, and tries again', async () => {
    let asked = 0;
    const { dialog, typing } = await openReceipt({ now: marked({ has_photo: true }) }, { [PHOTO]: () => (asked++ === 0 ? json({ success: false, message: 'Chek rasmi topilmadi.', data: [] }, 404) : picture()) });
    expect(await dialog.findByText("Chek rasmini ko'rsatib bo'lmadi")).toBeInTheDocument();
    await typing.click(dialog.getByRole('button', { name: 'Qayta urinish' }));
    expect(await dialog.findByRole('img', { name: 'Chek rasmi' })).toBeInTheDocument();
  });

  it('does not ask for the photo for someone who may not mark, and says that there is one', async () => {
    const { dialog, calls } = await openReceipt({ now: marked({ has_photo: true }) }, {}, OWNER.filter((key) => key !== 'pos.refund'));
    expect(dialog.getByText(/^Qo'shilgan, uni restoran egasi yoki menejer/)).toBeInTheDocument();
    expect(calls.some((call) => call.url.endsWith('/manual/photo'))).toBe(false);
  });
});

describe('Chek boshqa kassada chiqarilgan', () => {
  const toForm = async (state: { now: unknown }, routes: Parameters<typeof mockFetch>[0] = {}) => {
    const opened = await openReceipt(state, routes);
    await opened.typing.click(opened.dialog.getByRole('button', { name: 'Chek boshqa kassada chiqarilgan' }));
    return opened;
  };
  type Opened = Awaited<ReturnType<typeof toForm>>;
  const fill = async ({ dialog, typing }: Opened) => {
    await typing.type(dialog.getByLabelText('Kassa raqami'), 'EP000111');
    await typing.type(dialog.getByLabelText('Chek raqami'), '4217');
    fireEvent.change(dialog.getByLabelText('Chek vaqti'), { target: { value: '2026-10-21T10:30' } });
    await typing.type(dialog.getByLabelText('Chek summasi'), '77 000');
    await typing.type(dialog.getByLabelText('Sabab'), "Internet yo'q edi");
    await typing.click(dialog.getByRole('checkbox', { name: /Bu sotuv cheki boshqa kassada chiqqanini tasdiqlayman/ }));
  };
  const submit = ({ dialog, typing }: Opened) => typing.click(dialog.getByRole('button', { name: 'Belgilash' }));

  it('sends what the paper says, once every field and the yes are there', async () => {
    const state = { now: receipt() as unknown };
    const opened = await toForm(state, { [MARK]: () => ok((state.now = issued({ driver: 'external', provider: 'manual' }))) });
    expect(opened.dialog.getByRole('button', { name: 'Belgilash' })).toBeDisabled();
    await fill(opened);
    await submit(opened);
    expect(await opened.dialog.findByText("Chek qo'lda belgilandi. Rizqim uni boshqa yubormaydi.")).toBeInTheDocument();
    const [call] = opened.posts();
    expect(await call!.json()).toEqual({ terminal: 'EP000111', number: '4217', issued_at: new Date(2026, 9, 21, 10, 30).toISOString(), amount: '77000', reason: "Internet yo'q edi" });
    expect(call!.headers.get('Idempotency-Key')).toBeTruthy();
    expect(opened.dialog.getByText("Qo'lda belgilangan")).toBeInTheDocument();
  });

  it('sends the photo in a form, and refuses a file that is not one', async () => {
    const opened = await toForm({ now: receipt() }, { [MARK]: () => ok(issued({ provider: 'manual' })) });
    await fill(opened);
    const photo = opened.dialog.getByLabelText('Chek rasmi');
    fireEvent.change(photo, { target: { files: [new File(['x'], 'chek.pdf', { type: 'application/pdf' })] } });
    expect(opened.dialog.getByText(/10 MB dan oshmasligi kerak/)).toBeInTheDocument();
    expect(opened.dialog.getByRole('button', { name: 'Belgilash' })).toBeDisabled();
    fireEvent.change(photo, { target: { files: [new File(['x'], 'chek.jpg', { type: 'image/jpeg' })] } });
    await submit(opened);
    await waitFor(() => expect(opened.posts()).toHaveLength(1));
    expect(opened.posts()[0]!.headers.get('Content-Type')).toMatch(/^multipart\/form-data/);
  });

  it('checks the sum and the time before asking the server', async () => {
    const { dialog, typing } = await toForm({ now: receipt() });
    await typing.type(dialog.getByLabelText('Chek summasi'), '70000');
    expect(dialog.getByText(/Chek summasi Rizqimdagi summaga teng bo'lishi kerak: 77\D?000/)).toBeInTheDocument();
    fireEvent.change(dialog.getByLabelText('Chek vaqti'), { target: { value: '2999-01-01T10:00' } });
    expect(dialog.getByText("Chek vaqti to'lovdan oldin yoki kelajakda bo'lishi mumkin emas.")).toBeInTheDocument();
  });

  it('takes a second yes when the receipt may already be registered', async () => {
    let asked = 0;
    const opened = await toForm({ now: receipt() }, { [MARK]: () => (asked++ === 0 ? refuse(409, 'may_be_registered') : ok(issued({ provider: 'manual' }))) });
    await fill(opened);
    await submit(opened);
    expect(await opened.dialog.findByText(/unda summa ikki marta hisoblanadi/)).toBeInTheDocument();
    const anyway = opened.dialog.getByRole('button', { name: 'Baribir belgilash' });
    expect(anyway).toBeDisabled();
    await opened.typing.click(opened.dialog.getByRole('checkbox', { name: 'Tushundim, baribir belgilansin' }));
    await opened.typing.click(anyway);
    await waitFor(() => expect(opened.posts()).toHaveLength(2));
    const [first, second] = opened.posts();
    expect(await second!.json()).toMatchObject({ number: '4217', confirm_may_be_registered: true });
    expect(second!.headers.get('Idempotency-Key')).not.toBe(first!.headers.get('Idempotency-Key'));
  });

  it('repeats the same request after an answer that never came', async () => {
    let asked = 0;
    const opened = await toForm({ now: receipt() }, {
      [MARK]: () => {
        if (asked++ === 0) throw new TypeError('Failed to fetch');
        return ok(issued({ provider: 'manual' }));
      },
    });
    await fill(opened);
    await submit(opened);
    expect(await opened.dialog.findByText(/Javob kelmadi: belgilangani noma'lum/)).toBeInTheDocument();
    await submit(opened);
    await waitFor(() => expect(opened.posts()).toHaveLength(2));
    const [first, second] = opened.posts();
    expect(second!.headers.get('Idempotency-Key')).toBe(first!.headers.get('Idempotency-Key'));
  });

  it('shows the receipt as marked when the lost answer had marked it', async () => {
    const state = { now: receipt() as unknown };
    const opened = await toForm(state, {
      [MARK]: () => {
        state.now = issued({ driver: 'external', provider: 'manual' });
        throw new TypeError('Failed to fetch');
      },
    });
    await fill(opened);
    await submit(opened);
    expect(await opened.dialog.findByText(/Bu chek boshqa kassada chiqarilgan va qo'lda belgilangan/)).toBeInTheDocument();
  });

  it.each([
    [409, 'receipt_busy', {}, 'Chek hozir yuborilmoqda.'],
    [409, 'already_issued', {}, "Chek allaqachon ro'yxatdan o'tgan"],
    [409, 'receipt_withdrawn', {}, 'uning cheki endi yuborilmaydi'],
    [409, 'platform_receipt', {}, 'Bu chekni RIZQIM chiqaradi'],
    [409, 'receipt_already_used', { receipt_uuid: 'abcd1234-0000' }, 'boshqa sotuvga yozilgan (ABCD1234)'],
    [422, 'amount_mismatch', { expected: '77000.00' }, "Rizqimdagi summaga teng bo'lishi kerak: 77"],
    [422, 'issued_at_invalid', {}, "Chek vaqti to'lovdan oldin"],
    [409, 'bill_not_covered', {}, "Schyot hali to'liq to'lanmagan. Avval to'lovni oling"],
    [409, 'bill_void', {}, 'Bu schyot bekor qilingan.'],
    [422, 'original_receipt_invalid', {}, "avval sotuvning o'z cheki ro'yxatdan o'tishi kerak. Server matni."],
    [403, 'owner_only', {}, "faqat restoran egasi belgilay oladi"],
    [501, 'not_implemented', {}, 'Bu amal hali tayyor emas.'],
    [404, 'x', {}, 'Chek topilmadi yoki bu amal hozircha yoqilmagan.'],
  ])('a refusal has its own sentence: %i %s', async (status, reason, data, text) => {
    const opened = await toForm({ now: receipt() }, { [MARK]: () => refuse(status, reason, 'Server matni.', data) });
    await fill(opened);
    await submit(opened);
    await waitFor(() => expect(opened.dialog.getAllByRole('alert').some((said) => said.textContent?.includes(text))).toBe(true));
  });

  it('puts the server\'s word about a field beside the field', async () => {
    const opened = await toForm({ now: receipt() }, { [MARK]: () => json({ message: 'Chek rasmi majburiy.', errors: { photo: ['Chek rasmi majburiy.'] } }, 422) });
    await fill(opened);
    await submit(opened);
    await waitFor(() => expect(opened.dialog.getByLabelText('Chek rasmi')).toHaveAccessibleDescription(/Chek rasmi majburiy\./));
  });
});
