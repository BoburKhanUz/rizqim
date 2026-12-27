# partner_data

Hamkor ilovasining ma'lumot qatlami (docs/PHASE8_PLAN.md, 7-bo'lim). Flutter'ga bog'liq emas: `dart test`.

H0-A dagi tarkibi:

- `PartnerServer`: ilova serverdan so'raydigan hamma narsa **bitta interfeys** ortida (reja 6.2 ning H0 yo'llari).
  `HttpPartnerServer` haqiqiy so'rovlar, `FakePartnerServer` reja shakllaridan yasalgan soxta server (H0-S0/S1
  tayyor bo'lguncha va testlar uchun).
- Signal shakllari: `OpenAlert`, `AlertSubscription`, `ReceiptItem`.
- `ReceiptJournal` va `FieldTestStats`: Kotlin signal moduli yozgan qabul jurnalini o'qish va dala sinovi sonlari.
- `TimeFix`, `PhoneClock`, `ServerTime`: telefon soatiga ishonilmaydi. Qabul vaqti telefon yoqilgandan beri o'tgan
  vaqt va server javobidagi vaqt (`data.server_time`, bo'lmasa `Date` sarlavhasi) orqali server vaqtiga o'tkaziladi;
  tuzatib bo'lmagan kechikish `clock_suspect` va hech bir "ichida" soniga kirmaydi.

Buyurtmalar, ombor va amallar navbati H1-A1 da qo'shiladi.
