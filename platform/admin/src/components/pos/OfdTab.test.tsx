import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { OfdOverview, OfdReceiptRow, OfdSaleRow, OfdStoreCard, OfdStoreRow } from '@/lib/api/ofd';
import { json, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import { page } from './fixtures';
import { OfdTab } from './OfdTab';

const ME = (permissions: string[]) => ({ 'GET /auth/me': () => json(meBody({ permissions: permissions.map((name) => `admin.${name}`) })) });
const RECEIPT = '5f0c2a10-0000-4000-8000-0000000000f1';

const overview = (overrides: Partial<OfdOverview> = {}): OfdOverview => ({
  enabled: true,
  environment: 'test',
  ready: true,
  problems: [],
  commissioner_tin: '309876543',
  terminals: [
    {
      terminal_id: 'VG123456789012',
      environment: 'test',
      status: 'active',
      current: true,
      not_before: '2026-06-01T00:00:00+00:00',
      not_after: '2027-01-10T00:00:00+00:00',
      days_left: 19,
      valid: true,
      last_receipt_seq: 41,
      key_name: 'rizqim-marketplace-1',
      fingerprint: 'ab12cd34',
      activated_at: '2026-06-02T10:00:00+00:00',
      retired_at: null,
      signature_rejected_at: null,
      open_receipts: 1,
    },
    {
      terminal_id: 'VG000000000001',
      environment: 'test',
      status: 'retired',
      current: false,
      not_before: '2025-06-01T00:00:00+00:00',
      not_after: '2026-06-01T00:00:00+00:00',
      days_left: -204,
      valid: false,
      last_receipt_seq: 900,
      key_name: 'old',
      fingerprint: 'ff00',
      activated_at: '2025-06-02T10:00:00+00:00',
      retired_at: '2026-06-02T10:00:00+00:00',
      signature_rejected_at: null,
      open_receipts: 2,
    },
  ],
  receipts: { pending: 1, failed: 2, uncertain: 1, blocked: 3, manual_refunds: 1, last_accepted_at: '2026-12-22T09:00:00+00:00' },
  stores: { enabled: 4, komitent_missing: 1 },
  daily_report: { terminal_id: 'VG123456789012', report_date: '2026-12-21', status: 'accepted', sent_at: '2026-12-22T00:20:00+05:00' },
  ...overrides,
});

const storeRow = (overrides: Partial<OfdStoreRow> = {}): OfdStoreRow => ({
  id: 12,
  name: 'Lazzat Oshxona',
  enabled: false,
  ready: false,
  fiscal_enabled: true,
  komitent_id_kind: 'tin',
  komitent_id: '305123456',
  komitent: { status: null, checked_at: null, detail: null },
  ...overrides,
});

const storeCard = (overrides: Partial<OfdStoreCard> = {}): OfdStoreCard => ({
  store: { id: 12, name: 'Lazzat Oshxona' },
  enabled: false,
  ready: false,
  can_enable: true,
  commissioner_tin: '309876543',
  komitent: { status: null, checked_at: null, detail: null },
  local: {
    fiscal_enabled: true,
    komitent_id_kind: 'tin',
    komitent_id: '305123456',
    products_missing_mxik: 0,
    products_missing_package: 2,
    products_missing_package_sample: [
      { id: 1, name: 'Somsa' },
      { id: 2, name: 'Choy' },
    ],
    charges_missing_mxik: [],
    charges_missing_package: ['delivery'],
  },
  last_check: null,
  ...overrides,
});

const receiptRow = (overrides: Partial<OfdReceiptRow> = {}): OfdReceiptRow => ({
  id: 7,
  receipt_uuid: RECEIPT,
  store: { id: 12, name: 'Lazzat Oshxona' },
  order: { id: 501, short_code: 'A1B2C3' },
  terminal_id: 'VG123456789012',
  receipt_seq: 41,
  kind: 0,
  is_refund: false,
  amount: '86000.00',
  vat: '9214.29',
  status: 'rejected',
  uncertain: false,
  may_be_registered: false,
  sends: 1,
  receipt_status: 'failed',
  error: "OFD chekni rad etdi, kod 30: MXIK kodi noto'g'ri",
  ofd_code: 30,
  ofd_message: 'Wrong SPIC',
  receipt_time: '2026-12-22T12:00:00+00:00',
  created_at: '2026-12-22T12:00:01+00:00',
  last_sent_at: '2026-12-22T12:00:02+00:00',
  accepted_at: null,
  fiscal_sign: null,
  qr_url: null,
  non_fiscal: true,
  retryable: true,
  superseded: false,
  payment_id: 88,
  rebuildable: true,
  rebuild_refusal: null,
  ...overrides,
});

const saleRow = (overrides: Partial<OfdSaleRow> = {}): OfdSaleRow => ({
  payment_id: 91,
  store: { id: 12, name: 'Lazzat Oshxona' },
  order: { id: 502, short_code: 'D4E5F6' },
  provider: 'click',
  amount: '120000.00',
  paid_at: '2026-12-22T12:00:00+00:00',
  status: 'blocked',
  problems: [{ code: 'package_code_missing', text: "Buyurtmadagi qatorda qadoq kodi yo'q." }],
  receipt_uuid: null,
  rebuildable: true,
  rebuild_refusal: null,
  ...overrides,
});

async function reasonDialog(user: ReturnType<typeof userEvent.setup>, name: string, reason: string, confirm: string) {
  const dialog = await screen.findByRole('dialog', { name });
  const button = within(dialog).getByRole('button', { name: confirm });
  expect(button).toBeDisabled();
  await user.type(within(dialog).getByLabelText('Sabab'), reason);
  await user.click(button);
  return dialog;
}

describe('OfdTab', () => {
  it('shows the master switch, the environment, what stops the receipts and every VFM with its certificate', async () => {
    mockFetch({
      ...ME(['devices.view']),
      'GET /pos/ofd/overview': () => ok(overview({ ready: false, problems: [{ code: 'key_mismatch', text: 'OFD marketpleys: VFM VG123456789012 yopiq kaliti topilmadi.' }] })),
    });
    renderPage(<OfdTab />);

    expect(await screen.findByText('Bosh kalit yoqiq')).toBeInTheDocument();
    expect(screen.getByText("Chek yuborib bo'lmaydi")).toBeInTheDocument();
    expect(screen.getAllByText('OFD test serveri (fiskal emas)').length).toBeGreaterThan(0);
    expect(within(screen.getByRole('list', { name: 'Chek yuborishga nima xalaqit beryapti' })).getByText(/yopiq kaliti topilmadi/)).toBeInTheDocument();

    const terminals = within(screen.getByRole('list', { name: 'VFMlar (sertifikatlar)' })).getAllByRole('listitem');
    expect(terminals).toHaveLength(2);
    expect(within(terminals[0]!).getByRole('heading', { name: 'VFM VG123456789012' })).toBeInTheDocument();
    expect(within(terminals[0]!).getByText('Faol')).toBeInTheDocument();
    expect(within(terminals[0]!).getByText('10.01.2027 gacha (19 kun qoldi)')).toBeInTheDocument();
    expect(within(terminals[0]!).getByText('yangi cheklar shu bilan imzolanadi')).toBeInTheDocument();
    expect(within(terminals[1]!).getByText('Chiqarilgan')).toBeInTheDocument();
    expect(within(terminals[1]!).getByText('01.06.2026 da tugagan')).toBeInTheDocument();
    expect(within(terminals[1]!).getByText("2 ta: ular tugamaguncha kalit faylini o'chirmang")).toBeInTheDocument();
  });

  it('says so when the master switch is off', async () => {
    mockFetch({ ...ME(['devices.view']), 'GET /pos/ofd/overview': () => ok(overview({ enabled: false, ready: false, terminals: [] })) });
    renderPage(<OfdTab />);
    expect(await screen.findByText("Bosh kalit o'chiq")).toBeInTheDocument();
    expect(screen.getByText(/OFD_MARKETPLACE_ENABLED o'chiq/)).toBeInTheDocument();
    expect(screen.getByText("Sertifikat o'rnatilmagan")).toBeInTheDocument();
  });

  it('switches a store on with a reason and confirms its komitent by hand', async () => {
    const { callsTo } = mockFetch({
      ...ME(['devices.view', 'stores.manage']),
      'GET /pos/ofd/overview': () => ok(overview()),
      'GET /pos/ofd/stores': () => ok(page([storeRow()])),
      'GET /pos/ofd/stores/12': () => ok(storeCard()),
      'POST /pos/ofd/stores/12/switch': () => ok(storeCard({ enabled: true, ready: true }), { message: 'Yoqildi: yangi onlayn buyurtmalar chekini RIZQIM chiqaradi.' }),
      'POST /pos/ofd/stores/12/komitent': () => ok(storeCard({ enabled: true, ready: true, komitent: { status: 'manual', checked_at: '2026-12-22T12:00:00+00:00', detail: 'Skrinshot keldi' } }), { message: "Komitent qo'lda tasdiqlandi." }),
    });
    const user = userEvent.setup();
    renderPage(<OfdTab />);

    await user.click(await screen.findByRole('button', { name: 'Ovqatxonalar' }));
    const list = await screen.findByRole('list', { name: "OFD ovqatxonalari ro'yxati" });
    expect(within(list).getByText('Komitent: tekshirilmagan')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Hamma ovqatxonalar' }));
    await waitFor(() => expect(callsTo('GET', '/pos/ofd/stores').at(-1)?.query.get('scope')).toBe('all'));

    await user.click(await screen.findByRole('button', { name: 'Lazzat Oshxona tayyorgarligini ochish' }));
    expect(await screen.findByRole('heading', { name: 'Lazzat Oshxona' })).toBeInTheDocument();
    expect(screen.getByText(/RIZQIM STIRini \(309876543\) komissioner qilib/)).toBeInTheDocument();
    expect(screen.getByText('Masalan: Somsa, Choy')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Yoqish' }));
    await reasonDialog(user, 'Ovqatxonani OFD cheklariga yoqish', 'Shartnoma imzolandi', 'Yoqish');
    await waitFor(() => expect(callsTo('POST', '/pos/ofd/stores/12/switch').at(-1)?.body).toEqual({ enabled: true, reason: 'Shartnoma imzolandi' }));
    expect(await screen.findByText('Yoqildi: yangi onlayn buyurtmalar chekini RIZQIM chiqaradi.')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: "Komitentni qo'lda tasdiqlash" }));
    const dialog = await screen.findByRole('dialog', { name: "Komitentni qo'lda tasdiqlash" });
    await user.type(within(dialog).getByLabelText("Izoh (ekranda ko'rinadi)"), 'Skrinshot keldi');
    await user.type(within(dialog).getByLabelText('Sabab'), 'Tekshirildi');
    await user.click(within(dialog).getByRole('button', { name: 'Tasdiqlash' }));
    await waitFor(() => expect(callsTo('POST', '/pos/ofd/stores/12/komitent').at(-1)?.body).toEqual({ registered: true, reason: 'Tekshirildi', detail: 'Skrinshot keldi' }));
  });

  it('cannot switch on a store without a TIN, and a reader sees no write buttons', async () => {
    mockFetch({
      ...ME(['devices.view']),
      'GET /pos/ofd/overview': () => ok(overview()),
      'GET /pos/ofd/stores': () => ok(page([storeRow({ komitent_id: null, komitent_id_kind: null })])),
      'GET /pos/ofd/stores/12': () => ok(storeCard({ can_enable: false, local: { ...storeCard().local, komitent_id: null, komitent_id_kind: null } })),
    });
    const user = userEvent.setup();
    renderPage(<OfdTab />);
    await user.click(await screen.findByRole('button', { name: 'Ovqatxonalar' }));
    await user.click(await screen.findByRole('button', { name: 'Lazzat Oshxona tayyorgarligini ochish' }));
    expect(await screen.findByText(/STIR yoki JShShIR ko'rsatilmagan ovqatxonani yoqib bo'lmaydi/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Yoqish' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Hozir tekshirish' })).not.toBeInTheDocument();
  });

  it('lists the journal, sends the filters and retries an uncertain receipt after explaining that the same bytes are sent', async () => {
    const { callsTo } = mockFetch({
      ...ME(['devices.view', 'stores.manage']),
      'GET /pos/ofd/overview': () => ok(overview()),
      'GET /pos/ofd/receipts': () => ok(page([receiptRow({ status: 'allocated', uncertain: true, receipt_status: 'pending', rebuildable: false, rebuild_refusal: null, error: 'OFD javob bermadi', ofd_code: null })])),
      [`POST /pos/ofd/receipts/${RECEIPT}/retry`]: () => ok({ receipt_uuid: RECEIPT, status: 'issued', error: null, rows: [] }, { message: "Chek ro'yxatdan o'tdi." }),
    });
    const user = userEvent.setup();
    renderPage(<OfdTab />);

    await user.click(await screen.findByRole('button', { name: 'Cheklar jurnali' }));
    const list = await screen.findByRole('list', { name: 'OFD cheklari jurnali' });
    expect(within(list).getByRole('heading', { name: /Lazzat Oshxona · 86/ })).toBeInTheDocument();
    expect(within(list).getByText("OFD'da ro'yxatdan o'tgan bo'lishi mumkin")).toBeInTheDocument();
    expect(within(list).getByText('VFM VG123456789012 · № 41')).toBeInTheDocument();
    expect(within(list).getByText('Buyurtma A1B2C3')).toBeInTheDocument();
    expect(within(list).queryByRole('button', { name: /qayta tuzib yuborish/ })).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Faqat javobsiz qolganlar' }));
    await waitFor(() => expect(callsTo('GET', '/pos/ofd/receipts').at(-1)?.query.get('uncertain')).toBe('1'));
    await user.click(screen.getByRole('button', { name: 'Rad etilgan' }));
    await waitFor(() => expect(callsTo('GET', '/pos/ofd/receipts').at(-1)?.query.get('status')).toBe('rejected'));

    await user.click(await screen.findByRole('button', { name: 'VG123456789012 № 41 chekini qayta yuborish' }));
    const dialog = await screen.findByRole('dialog', { name: 'Chekni qayta yuborish' });
    expect(within(dialog).getByText(/avvalgi hujjat o'zgarishsiz \(bayt-bayt\) qayta yuboriladi/)).toBeInTheDocument();
    await reasonDialog(user, 'Chekni qayta yuborish', 'Javob kelmagan', 'Yuborish');
    await waitFor(() => expect(callsTo('POST', `/pos/ofd/receipts/${RECEIPT}/retry`).at(-1)?.body).toEqual({ reason: 'Javob kelmagan' }));
    expect(await screen.findByText("Chek ro'yxatdan o'tdi.")).toBeInTheDocument();
  });

  it('rebuilds a blocked sale after a confirmation and shows the refusal of the server', async () => {
    let refused = true;
    const { callsTo } = mockFetch({
      ...ME(['devices.view', 'stores.manage']),
      'GET /pos/ofd/overview': () => ok(overview()),
      'GET /pos/ofd/sales': () => ok(page([saleRow(), saleRow({ payment_id: 92, status: 'failed', rebuildable: false, rebuild_refusal: "Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin (VFM VG1, chek raqami 7)", problems: [] })])),
      'POST /pos/ofd/sales/91/rebuild': () => {
        if (refused) {
          refused = false;
          return refusal(422, "Chekni hali ham tuzib bo'lmaydi: ovqatxona ma'lumotlari to'liq emas.", { reason: 'still_blocked', problems: [{ code: 'mxik_missing', text: "Buyurtmadagi taomda MXIK kodi yo'q." }] }, { code: 'still_blocked' });
        }
        return ok({ receipt_uuid: RECEIPT, status: 'issued', error: null, rebuilt: 0, rows: [] }, { message: "Chek qayta tuzildi va ro'yxatdan o'tdi." });
      },
    });
    const user = userEvent.setup();
    renderPage(<OfdTab />);

    await user.click(await screen.findByRole('button', { name: "To'xtab qolgan sotuvlar" }));
    const list = await screen.findByRole('list', { name: "Cheki to'xtab qolgan sotuvlar" });
    expect(within(list).getByText("Buyurtmadagi qatorda qadoq kodi yo'q.")).toBeInTheDocument();
    // The one the OFD may hold offers no rebuild, and says why
    expect(within(list).getByText(/Qayta tuzib bo'lmaydi: Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin/)).toBeInTheDocument();
    expect(within(list).getAllByRole('button', { name: 'Lazzat Oshxona sotuvini qayta tuzib yuborish' })).toHaveLength(1);

    await user.click(within(list).getByRole('button', { name: 'Lazzat Oshxona sotuvini qayta tuzib yuborish' }));
    const dialog = await screen.findByRole('dialog', { name: 'Chekni qayta tuzib yuborish' });
    expect(within(dialog).getByText(/ikki marta chek xavfi/)).toBeInTheDocument();
    await reasonDialog(user, 'Chekni qayta tuzib yuborish', "Qadoq kodi to'ldirildi", 'Qayta tuzish va yuborish');
    expect(await within(dialog).findByText(/Chekni hali ham tuzib bo'lmaydi/)).toBeInTheDocument();
    // What the store still has to fix is named in the dialog, and the lists are read again after the refusal too
    expect(within(within(dialog).getByRole('list', { name: 'Tuzatilishi kerak' })).getByText("Buyurtmadagi taomda MXIK kodi yo'q.")).toBeInTheDocument();
    await waitFor(() => expect(callsTo('GET', '/pos/ofd/sales').length).toBeGreaterThan(1));
    await user.click(within(dialog).getByRole('button', { name: 'Qayta tuzish va yuborish' }));
    await waitFor(() => expect(callsTo('POST', '/pos/ofd/sales/91/rebuild')).toHaveLength(2));
    expect(callsTo('POST', '/pos/ofd/sales/91/rebuild').at(-1)?.body).toEqual({ reason: "Qadoq kodi to'ldirildi" });
    expect(await screen.findByText("Chek qayta tuzildi va ro'yxatdan o'tdi.")).toBeInTheDocument();
  });

  it('marks a number refused after an unanswered send, filters by it and offers only the retry with the same bytes', async () => {
    const { callsTo } = mockFetch({
      ...ME(['devices.view', 'stores.manage']),
      'GET /pos/ofd/overview': () => ok(overview()),
      'GET /pos/ofd/receipts': () =>
        ok(page([receiptRow({ status: 'rejected', uncertain: false, may_be_registered: true, receipt_status: 'failed', retryable: true, rebuildable: false, rebuild_refusal: "Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin (VFM VG123456789012, chek raqami 41)" })])),
    });
    const user = userEvent.setup();
    renderPage(<OfdTab />);

    await user.click(await screen.findByRole('button', { name: 'Cheklar jurnali' }));
    const list = await screen.findByRole('list', { name: 'OFD cheklari jurnali' });
    expect(within(list).getByText("Javobsiz urinishdan so'ng rad etilgan: OFD'da bo'lishi mumkin, qayta tuzilmaydi")).toBeInTheDocument();
    expect(within(list).getByText(/Qayta tuzib bo'lmaydi: Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin/)).toBeInTheDocument();
    expect(within(list).queryByRole('button', { name: /qayta tuzib yuborish/ })).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: "OFD'da bo'lishi mumkin (rad etilganlar ham)" }));
    await waitFor(() => expect(callsTo('GET', '/pos/ofd/receipts').at(-1)?.query.get('may_be_registered')).toBe('1'));

    await user.click(await screen.findByRole('button', { name: 'VG123456789012 № 41 chekini qayta yuborish' }));
    const dialog = await screen.findByRole('dialog', { name: 'Chekni qayta yuborish' });
    expect(within(dialog).getByText(/avvalgi hujjat o'zgarishsiz \(bayt-bayt\) qayta yuboriladi/)).toBeInTheDocument();
  });

  it('issues the refund receipt of a cancelled order whose money went back by hand', async () => {
    const { callsTo } = mockFetch({
      ...ME(['devices.view', 'stores.manage']),
      'GET /pos/ofd/overview': () => ok(overview()),
      'GET /pos/ofd/sales': () => ok(page([saleRow({ payment_id: 95, status: 'manual_refund', problems: [], receipt_uuid: RECEIPT, rebuildable: false, rebuild_refusal: "Bu to'lovning cheki allaqachon ro'yxatdan o'tgan.", provider: 'click' })])),
      'POST /pos/ofd/sales/95/manual-refund': () => ok({ receipt_uuid: RECEIPT, status: 'issued', error: null, amount: '86000.00', rows: [] }, { message: "Qaytarish cheki ro'yxatdan o'tdi." }),
    });
    const user = userEvent.setup();
    renderPage(<OfdTab />);

    // The overview counts them
    expect(await screen.findByText('Qaytarish cheki kutilmoqda')).toBeInTheDocument();
    await user.click(await screen.findByRole('button', { name: "To'xtab qolgan sotuvlar" }));
    await user.click(await screen.findByRole('button', { name: "Qo'lda qaytarilgan" }));
    await waitFor(() => expect(callsTo('GET', '/pos/ofd/sales').at(-1)?.query.get('status')).toBe('manual_refund'));
    expect(await screen.findByText(/Pul mijozga qaytarilgach «Qaytarish chekini chiqarish»ni bosing/)).toBeInTheDocument();
    const list = await screen.findByRole('list', { name: "Cheki to'xtab qolgan sotuvlar" });
    // Not a stuck sale: no rebuild and no "cannot be rebuilt" line, only the refund receipt
    expect(within(list).queryByRole('button', { name: /qayta tuzib yuborish/ })).not.toBeInTheDocument();
    expect(within(list).queryByText(/Qayta tuzib bo'lmaydi/)).not.toBeInTheDocument();

    await user.click(within(list).getByRole('button', { name: 'Lazzat Oshxona sotuvi uchun qaytarish chekini chiqarish' }));
    const dialog = await screen.findByRole('dialog', { name: 'Qaytarish chekini chiqarish' });
    expect(within(dialog).getByText(/provayder \(Click\/Payme\) kabinetida tekshiring/)).toBeInTheDocument();
    await reasonDialog(user, 'Qaytarish chekini chiqarish', 'Click kabinetida qaytarildi', 'Chekni chiqarish');
    await waitFor(() => expect(callsTo('POST', '/pos/ofd/sales/95/manual-refund').at(-1)?.body).toEqual({ reason: 'Click kabinetida qaytarildi' }));
    expect(await screen.findByText("Qaytarish cheki ro'yxatdan o'tdi.")).toBeInTheDocument();
  });

  it('hides the refund receipt button from a member who may only read', async () => {
    mockFetch({
      ...ME(['devices.view']),
      'GET /pos/ofd/overview': () => ok(overview()),
      'GET /pos/ofd/sales': () => ok(page([saleRow({ payment_id: 95, status: 'manual_refund', problems: [], rebuildable: false, rebuild_refusal: null })])),
    });
    const user = userEvent.setup();
    renderPage(<OfdTab />);
    await user.click(await screen.findByRole('button', { name: "To'xtab qolgan sotuvlar" }));
    const list = await screen.findByRole('list', { name: "Cheki to'xtab qolgan sotuvlar" });
    expect(within(list).getByText(/OFD'da qaytarish cheki hali yo'q/)).toBeInTheDocument();
    expect(within(list).queryByRole('button', { name: /qaytarish chekini chiqarish/ })).not.toBeInTheDocument();
  });

  it('lists the daily reports with the answer of the OFD for a refused one', async () => {
    mockFetch({
      ...ME(['devices.view']),
      'GET /pos/ofd/overview': () => ok(overview()),
      'GET /pos/ofd/daily-reports': () =>
        ok(
          page([
            { id: 2, terminal_id: 'VG123456789012', report_date: '2026-12-21', status: 'failed', attempts: 4, sent_at: null, receipts: 3, sales: '150000.00', refunds: '50000.00', vat: '10714.28', ofd_code: 10, ofd_message: 'Bad value' },
            { id: 1, terminal_id: 'VG123456789012', report_date: '2026-12-20', status: 'accepted', attempts: 1, sent_at: '2026-12-21T00:20:00+05:00', receipts: 5, sales: '500000.00', refunds: '0.00', vat: '53571.43', ofd_code: 0, ofd_message: null },
          ]),
        ),
    });
    const user = userEvent.setup();
    renderPage(<OfdTab />);
    await user.click(await screen.findByRole('button', { name: 'Kunlik hisobotlar' }));
    const rows = within(await screen.findByRole('list', { name: 'OFD kunlik hisobotlari' })).getAllByRole('listitem');
    expect(within(rows[0]!).getByRole('heading', { name: '21.12.2026 · VFM VG123456789012' })).toBeInTheDocument();
    expect(within(rows[0]!).getByText('Rad etilgan')).toBeInTheDocument();
    expect(within(rows[0]!).getByText('OFD javobi: kod 10 · Bad value')).toBeInTheDocument();
    expect(within(rows[1]!).getByText('Qabul qilingan')).toBeInTheDocument();
    expect(within(rows[1]!).getByText('Cheklar: 5')).toBeInTheDocument();
  });
});
