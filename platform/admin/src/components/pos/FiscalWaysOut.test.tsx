import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import type { FiscalCard, FiscalManualMark } from '@/lib/api/pos';
import { json, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import { fiscalCard, fiscalRow, page } from './fixtures';
import { FiscalTab } from './FiscalTab';

// Config fiscal.refused_ways_out: the receipts carry `failure_kind`, `may_be_registered`, `can_rebuild` and `revisions`

const UUID = '5f0c2a10-0000-4000-8000-000000000001';
const CARD = `GET /pos/fiscal-receipts/${UUID}`;
const RETRY = `/pos/fiscal-receipts/${UUID}/retry`;
const MARK = `/pos/fiscal-receipts/${UUID}/manual`;
const ME = (...permissions: string[]) => ({ 'GET /auth/me': () => json(meBody({ permissions: permissions.map((name) => `admin.${name}`) })) });

const refused = (over: Partial<FiscalCard> = {}) => fiscalCard({ failure_kind: 'refused', may_be_registered: false, can_rebuild: true, revisions: [], ...over });
const issued = (over: Partial<FiscalCard> = {}) => refused({ status: 'issued', error: null, full_error: null, failure_kind: null, can_rebuild: false, retryable: false, ...over });

const mark = (over: Partial<FiscalManualMark> = {}): FiscalManualMark => ({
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
const marked = (over: Partial<FiscalManualMark> = {}) => issued({ driver: 'external', provider: 'manual', terminal_id: 'EP000222', receipt_number: '4217', manual_mark: mark(over) });

async function openCard(state: { now: FiscalCard }, routes: Parameters<typeof mockFetch>[0] = {}, permissions = ['devices.view', 'stores.manage']) {
  const mocked = mockFetch({ ...ME(...permissions), [CARD]: () => ok(state.now), ...routes });
  const user = userEvent.setup();
  renderPage(<FiscalTab selected={UUID} onSelect={() => {}} />);
  await screen.findByRole('heading', { name: /Lazzat Oshxona/ });
  return { ...mocked, user };
}

describe('what happened to the receipt', () => {
  it.each([
    ['refused', 'Provayder chekni rad etdi.', 'Rad etilgan'],
    ['unanswered', "Provayderdan hali javob yo'q.", 'Javob kelmagan'],
    ['internal', 'Chek provayderga yetib bormadi.', 'Yuborilmagan'],
  ] as const)('%s', async (kind, text, pill) => {
    await openCard({ now: refused({ failure_kind: kind, may_be_registered: kind === 'unanswered' }) });
    expect(screen.getByText(text)).toBeInTheDocument();
    expect(screen.getByText(pill)).toBeInTheDocument();
    expect(screen.queryAllByRole('note')).toHaveLength(kind === 'unanswered' ? 1 : 0);
  });

  it('a withdrawn receipt is never sent, and is not called a Payme/Click one', async () => {
    await openCard({ now: refused({ status: 'withdrawn', retryable: false }) });
    expect(screen.getByText('Yuborilmaydi')).toBeInTheDocument();
    expect(screen.getByText(/Sotuv puli to'liq qaytarilgan/)).toBeInTheDocument();
    expect(screen.queryByText(/Payme yoki Click/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Qayta yuborish' })).not.toBeInTheDocument();
  });

  it('a receipt marked by hand says so, with the till it came from', async () => {
    await openCard({ now: issued({ driver: 'external', provider: 'manual', terminal_id: 'EP000111' }) });
    expect(screen.getByText("Qo'lda belgilangan")).toBeInTheDocument();
    expect(screen.getByText('EP000111')).toBeInTheDocument();
  });

  it('keeps what was sent before', async () => {
    await openCard({
      now: issued({ revisions: [{ revision: 0, lines: [{ name: 'Eski osh', mxik_code: '1', amount: '86000.00' }], vat_total: '9214.29', failure_kind: 'refused', error: "Kod noto'g'ri", attempts: 2, replaced_by: { id: 3, name: 'Aziza' }, replaced_at: '2026-11-10T14:00:00+05:00' }] }),
    });
    const history = screen.getByRole('list', { name: 'Avvalgi yuborishlar' });
    for (const text of ["1-ma'lumot", 'Rad etilgan', "Kod noto'g'ri", 'Eski osh', 'Aziza']) expect(history).toHaveTextContent(text);
  });

  it('lists the kind of failure and offers the withdrawn filter', async () => {
    const { callsTo, user } = await (async () => {
      const mocked = mockFetch({ ...ME('devices.view'), 'GET /pos/fiscal-receipts': () => ok(page([{ ...fiscalRow(), failure_kind: 'refused' }, { ...fiscalRow({ uuid: 'w', status: 'withdrawn', retryable: false }), failure_kind: null }], { summary: { failed: 1, pending: 0, by_driver: [] } })) });
      renderPage(<FiscalTab selected={null} onSelect={() => {}} />);
      return { ...mocked, user: userEvent.setup() };
    })();
    const list = await screen.findByRole('list', { name: "Fiskal cheklar ro'yxati" });
    expect(within(list).getByText('Rad etilgan')).toBeInTheDocument();
    expect(within(list).queryByText("Payme/Click ro'yxatdan o'tkazgan")).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Yuborilmaydi' }));
    await waitFor(() => expect(callsTo('GET', '/pos/fiscal-receipts').at(-1)?.query.get('status')).toBe('withdrawn'));
  });

  it('a member without stores.manage sees the facts alone', async () => {
    await openCard({ now: refused() }, {}, ['devices.view']);
    expect(screen.getByText('Provayder chekni rad etdi.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Qayta yuborish' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Chek boshqa kassada chiqarilgan' })).not.toBeInTheDocument();
  });
});

describe('the receipt of the other till', () => {
  const PHOTO = `GET /pos/fiscal-receipts/${UUID}/manual/photo`;
  const picture = () => new Response(new Uint8Array([255, 216, 255]), { status: 200, headers: { 'Content-Type': 'image/jpeg' } });
  const stubUrls = () => {
    const revoked = vi.fn();
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:chek'), revokeObjectURL: revoked }));
    return revoked;
  };

  it('says what the paper says, who wrote it and who agreed, each once', async () => {
    await openCard({ now: marked({ approved_by: { id: 1, name: 'Bobur' }, may_be_registered: true }) });
    const facts = screen.getByRole('region', { name: 'Boshqa kassadagi chek' });
    for (const text of ['EP000222', '4217', '998877', "Internet yo'q edi", 'Aziza', 'Bobur']) expect(facts).toHaveTextContent(text);
    expect(screen.getAllByText('EP000222')).toHaveLength(1);
    expect(within(facts).getByRole('note')).toHaveTextContent('Unda summa ikki marta hisoblangan.');
    expect(screen.queryByRole('img')).not.toBeInTheDocument();
  });

  it('names the RIZQIM team when it was marked here', async () => {
    await openCard({ now: marked({ by_rizqim: true, marked_by: null }) });
    expect(screen.getByRole('region', { name: 'Boshqa kassadagi chek' })).toHaveTextContent('RIZQIM jamoasi');
  });

  it('shows the photo, says when it cannot be drawn, and lets its URL go', async () => {
    const revoked = stubUrls();
    await openCard({ now: marked({ has_photo: true }) }, { [PHOTO]: picture });
    const photo = await screen.findByRole('img', { name: 'Chek rasmi' });
    expect(photo).toHaveAttribute('src', 'blob:chek');
    fireEvent.error(photo);
    expect(screen.getByRole('alert')).toHaveTextContent("Chek rasmini ko'rsatib bo'lmadi");
    cleanup();
    expect(revoked).toHaveBeenCalledWith('blob:chek');
  });

  it('says that the photo did not load, and tries again', async () => {
    stubUrls();
    let asked = 0;
    const { user } = await openCard({ now: marked({ has_photo: true }) }, { [PHOTO]: () => (asked++ === 0 ? refusal(404, 'Chek rasmi topilmadi.', { reason: 'not_found' }) : picture()) });
    expect(await screen.findByText("Chek rasmini ko'rsatib bo'lmadi")).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Qayta urinish' }));
    expect(await screen.findByRole('img', { name: 'Chek rasmi' })).toBeInTheDocument();
  });

  it('does not ask for the photo without stores.manage, and says that there is one', async () => {
    const { callsTo } = await openCard({ now: marked({ has_photo: true }) }, {}, ['devices.view']);
    expect(screen.getByText("Qo'shilgan, uni ko'rishga ruxsatingiz yo'q")).toBeInTheDocument();
    expect(callsTo('GET', `/pos/fiscal-receipts/${UUID}/manual/photo`)).toHaveLength(0);
  });
});

describe('Qayta yuborish', () => {
  const resend = async (opened: Awaited<ReturnType<typeof openCard>>) => {
    await opened.user.click(screen.getByRole('button', { name: 'Qayta yuborish' }));
    const dialog = within(await screen.findByRole('dialog', { name: 'Chekni qayta yuborish' }));
    await opened.user.type(dialog.getByLabelText('Sabab'), 'Kod tuzatildi');
    await opened.user.click(dialog.getByRole('button', { name: 'Yuborish' }));
    return dialog;
  };

  it('says that the lines come from today\'s menu, and asks for a yes to a new tax regime', async () => {
    let asked = 0;
    const opened = await openCard({ now: refused() }, { [`POST ${RETRY}`]: () => (asked++ === 0 ? refusal(409, 'x', { reason: 'tax_regime_changed', stored: 'vat', current: 'turnover' }) : ok(issued())) });
    const dialog = await resend(opened);
    expect(screen.getByText(/Chek bugungi menyudagi MXIK, QQS va nom bilan qayta tuziladi/)).toBeInTheDocument();
    expect(await dialog.findByText("Sotuvdan keyin soliq rejimi o'zgargan. Sotuv paytida: QQS to'lovchi. Hozir: Aylanma soliq.")).toBeInTheDocument();
    const go = dialog.getByRole('button', { name: 'Yuborish' });
    expect(go).toBeDisabled();
    await opened.user.click(dialog.getByRole('checkbox'));
    await opened.user.click(go);
    expect(await screen.findByText("Chek ro'yxatdan o'tdi.")).toBeInTheDocument();
    expect(opened.callsTo('POST', RETRY).map((call) => call.body)).toEqual([{ reason: 'Kod tuzatildi' }, { reason: 'Kod tuzatildi', accept_regime_change: true }]);
  });

  it('gives the server\'s words when the old lines went because the new ones could not be made', async () => {
    const said = "Chek hali ro'yxatdan o'tmadi: Provayder rad etdi. \"Osh\" uchun MXIK kodi yo'q.";
    const opened = await openCard({ now: refused() }, { [`POST ${RETRY}`]: () => ok(refused(), { message: said }) });
    await resend(opened);
    expect(await screen.findByText(said)).toBeInTheDocument();
  });

  it.each([
    [409, 'receipt_busy', 'Chek hozir yuborilmoqda.'],
    [409, 'may_be_registered', 'Chek soliqqa tushgan-tushmagani aniq emas'],
    [422, 'already_issued', "Chek allaqachon ro'yxatdan o'tgan"],
    [422, 'receipt_withdrawn', 'uning cheki endi yuborilmaydi'],
    [409, 'platform_receipt', 'Bu platforma cheki'],
    [409, 'sale_changed', 'Schyot summasi chekdagi summaga teng emas, shuning uchun chek yuborilmadi.'],
    [422, 'original_receipt_invalid', "avval sotuvning o'z cheki ro'yxatdan o'tishi kerak. Server matni."],
    [422, 'mxik_missing', "MXIK kodi yo'q. Avval do'kon kodni kiritsin. Server matni."],
    [422, 'invalid_document', "yuborib bo'lmaydi. Server matni."],
    [422, 'idempotency_conflict', 'turi yoki summasi boshqa chek bor'],
    [501, 'not_implemented', 'Bu amal hali tayyor emas.'],
    [500, 'x', "Javob kelmadi: natijasi noma'lum."],
  ])('a refusal has its own sentence: %i %s', async (status, reason, text) => {
    const opened = await openCard({ now: refused() }, { [`POST ${RETRY}`]: () => refusal(status, 'Server matni.', { reason }) });
    await resend(opened);
    await waitFor(() => expect(screen.getAllByRole('alert').some((said) => said.textContent?.includes(text))).toBe(true));
  });
});

describe('Chek boshqa kassada chiqarilgan', () => {
  const fill = async ({ user }: Awaited<ReturnType<typeof openCard>>) => {
    await user.click(screen.getByRole('button', { name: 'Chek boshqa kassada chiqarilgan' }));
    const dialog = within(await screen.findByRole('dialog', { name: 'Chek boshqa kassada chiqarilgan' }));
    await user.type(dialog.getByLabelText('Kassa (terminal) raqami'), 'EP000111');
    await user.type(dialog.getByLabelText('Chek raqami'), '4217');
    fireEvent.change(dialog.getByLabelText('Chek vaqti'), { target: { value: '2026-11-10T13:30' } });
    await user.type(dialog.getByLabelText('Chek summasi'), '86 000');
    await user.type(dialog.getByLabelText('Sabab'), "Do'kon rasmini yubordi");
    await user.click(dialog.getByRole('checkbox'));
    return dialog;
  };

  it('sends what the paper says with a key', async () => {
    const state = { now: refused() };
    const opened = await openCard(state, { [`POST ${MARK}`]: () => ok((state.now = issued({ driver: 'external', provider: 'manual' }))) });
    const dialog = await fill(opened);
    await opened.user.click(dialog.getByRole('button', { name: 'Belgilash' }));
    expect(await screen.findByText("Chek qo'lda belgilandi. Rizqim uni boshqa yubormaydi.")).toBeInTheDocument();
    const [call] = opened.callsTo('POST', MARK);
    expect(call!.body).toEqual({ terminal: 'EP000111', number: '4217', issued_at: new Date(2026, 10, 10, 13, 30).toISOString(), amount: '86000', reason: "Do'kon rasmini yubordi" });
    expect(call!.headers.get('Idempotency-Key')).toBeTruthy();
    expect(await screen.findByText("Qo'lda belgilangan")).toBeInTheDocument();
  });

  it('refuses another sum and a file that is no photo; a photo goes in a form', async () => {
    const opened = await openCard({ now: refused() }, { [`POST ${MARK}`]: () => ok(issued()) });
    const dialog = await fill(opened);
    await opened.user.type(dialog.getByLabelText('Chek summasi'), '1');
    expect(dialog.getByText(/Rizqimdagi summaga teng bo'lishi kerak/)).toBeInTheDocument();
    expect(dialog.getByRole('button', { name: 'Belgilash' })).toBeDisabled();
    await opened.user.type(dialog.getByLabelText('Chek summasi'), '{Backspace}');
    const photo = dialog.getByLabelText('Chek rasmi');
    fireEvent.change(photo, { target: { files: [new File(['x'], 'a.pdf', { type: 'application/pdf' })] } });
    expect(dialog.getByRole('button', { name: 'Belgilash' })).toBeDisabled();
    fireEvent.change(photo, { target: { files: [new File(['x'], 'a.png', { type: 'image/png' })] } });
    await opened.user.click(dialog.getByRole('button', { name: 'Belgilash' }));
    await waitFor(() => expect(opened.callsTo('POST', MARK)).toHaveLength(1));
    expect(opened.callsTo('POST', MARK)[0]!.headers.get('Content-Type')).toMatch(/^multipart\/form-data/);
  });

  it('takes a second yes when the receipt may already be registered', async () => {
    let asked = 0;
    const opened = await openCard({ now: refused() }, { [`POST ${MARK}`]: () => (asked++ === 0 ? refusal(409, 'x', { reason: 'may_be_registered' }) : ok(issued())) });
    const dialog = await fill(opened);
    await opened.user.click(dialog.getByRole('button', { name: 'Belgilash' }));
    expect(await dialog.findByText(/unda summa ikki marta hisoblanadi/)).toBeInTheDocument();
    expect(dialog.getByRole('button', { name: 'Baribir belgilash' })).toBeDisabled();
    await opened.user.click(dialog.getByRole('checkbox', { name: 'Tushundim, baribir belgilansin' }));
    await opened.user.click(dialog.getByRole('button', { name: 'Baribir belgilash' }));
    await waitFor(() => expect(opened.callsTo('POST', MARK)).toHaveLength(2));
    expect(opened.callsTo('POST', MARK)[1]!.body).toMatchObject({ confirm_may_be_registered: true });
  });

  it('repeats the same request after a lost answer, also in a dialog opened anew', async () => {
    let asked = 0;
    const opened = await openCard({ now: refused() }, {
      [`POST ${MARK}`]: () => {
        if (asked++ === 0) throw new TypeError('Failed to fetch');
        return ok(issued());
      },
    });
    const first = await fill(opened);
    await opened.user.click(first.getByRole('button', { name: 'Belgilash' }));
    expect(await first.findByText(/Javob kelmadi: natijasi noma'lum/)).toBeInTheDocument();
    await opened.user.click(first.getByRole('button', { name: 'Bekor qilish' }));
    const second = await fill(opened);
    await opened.user.click(second.getByRole('button', { name: 'Belgilash' }));
    await waitFor(() => expect(opened.callsTo('POST', MARK)).toHaveLength(2));
    const keys = opened.callsTo('POST', MARK).map((call) => call.headers.get('Idempotency-Key'));
    expect(keys[1]).toBe(keys[0]);
  });

  it.each([
    [409, 'receipt_busy', {}, 'Chek hozir yuborilmoqda.'],
    [409, 'already_issued', {}, "Chek allaqachon ro'yxatdan o'tgan"],
    [409, 'receipt_withdrawn', {}, 'uning cheki endi yuborilmaydi'],
    [409, 'platform_receipt', {}, 'Bu platforma cheki'],
    [409, 'receipt_already_used', { receipt_uuid: 'abcd1234-0000' }, 'boshqa sotuvga yozilgan (ABCD1234)'],
    [422, 'amount_mismatch', { expected: '86000.00' }, "Rizqimdagi summaga teng bo'lishi kerak: 86"],
    [422, 'issued_at_invalid', {}, "Chek vaqti to'lovdan oldin"],
    [404, 'not_found', {}, 'Chek topilmadi yoki bu amal hozircha yoqilmagan.'],
    [501, 'not_implemented', {}, 'Bu amal hali tayyor emas.'],
  ])('a refusal has its own sentence: %i %s', async (status, reason, data, text) => {
    const opened = await openCard({ now: refused() }, { [`POST ${MARK}`]: () => refusal(status, 'Server matni.', { reason, ...data }) });
    const dialog = await fill(opened);
    await opened.user.click(dialog.getByRole('button', { name: 'Belgilash' }));
    await waitFor(() => expect(screen.getAllByRole('alert').some((said) => said.textContent?.includes(text))).toBe(true));
  });

  it.each([
    [409, 'bill_not_covered', "Schyot hali to'liq to'lanmagan."],
    [409, 'bill_void', 'Bu schyot bekor qilingan.'],
    [422, 'original_receipt_invalid', "avval sotuvning o'z cheki ro'yxatdan o'tishi kerak. Server matni."],
  ])('a refusal of the mark has its own sentence: %i %s', async (status, reason, text) => {
    const opened = await openCard({ now: refused() }, { [`POST ${MARK}`]: () => refusal(status, 'Server matni.', { reason }) });
    const dialog = await fill(opened);
    await opened.user.click(dialog.getByRole('button', { name: 'Belgilash' }));
    await waitFor(() => expect(screen.getAllByRole('alert').some((said) => said.textContent?.includes(text))).toBe(true));
  });
});
