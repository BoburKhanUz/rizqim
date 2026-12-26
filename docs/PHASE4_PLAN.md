# 4-bosqich rejasi: RIZQIM boshqaruv markazi va yangi billing

Holat: **tasdiqlangan** (27.10.2026). P4-01 tugadi (PR #14), **1-to'lqin tugadi** (PR #15); keyingisi — 2-to'lqin.
Egasining qarorlari: 12-bo'lim.

## 1. Nima uchun

RIZQIM ikki biznesdan iborat:

1. **Marketpleys** — bitta RIZQIM Telegram boti va Mini App orqali ovqat buyurtma qilish va yetkazib berish;
   daromad — buyurtmadan foiz (komissiya).
2. **B2B SaaS** — ovqatxonalarni tez ulash va qamrash uchun pullik POS (kassa, ofitsiant, KDS, bron, nasiya);
   daromad — oylik yoki yillik obuna.

Hozirgi superadmin paneli (Filament, `/superadmin`) loyiha boshida oddiy "restoranlar ro'yxati va balans" uchun
yozilgan va bu ikki biznesni boshqarishga mos emas: inglizcha-o'zbekcha aralash, "Laravel" nomi bilan, jonli
buyurtmalar, ovqatxonani ulash jarayoni, POS obunalari, qurilmalar, fiskal xatolar va tizim xatolarini ko'rsatmaydi.
Jamoa rollari va 2FA yo'q.

**Maqsad:** RIZQIM jamoasi butun platformani bitta joydan — **RIZQIM boshqaruv markazi**dan — boshqaradi:
muammoni birinchi bo'lib ko'radi, ovqatxonani bir kunda ulaydi, pulni xatosiz yuritadi, B2B mijozlar sog'lig'ini
kuzatadi.

## 2. Muvaffaqiyat o'lchovlari

| O'lchov | Maqsad |
|---|---|
| Muammoli buyurtmani (qabul qilinmagan, kechikkan) ko'rib, aralashish vaqti | 5 daqiqadan kam |
| Ovqatxonani arizadan birinchi buyurtmagacha ulash | 1–2 ish kuni |
| Ishlamay qolgan kassa yoki fiskal xato haqida bilish | 10 daqiqa ichida, ovqatxona aytmasidan oldin |
| Oy yopilishi (hisob-fakturalar, payoutlar, daromad hisoboti) | Bir kunda, qo'lda Excel'siz |
| Eski Filament panel kerak bo'lmay qolishi | 3-to'lqin oxirida |

## 3. Kimlar ishlatadi va kuni qanday o'tadi

| Xodim | Kundalik ishi markazda |
|---|---|
| **Operator** (navbatchi) | Ertalab "Bugun"ni ochadi: muammoli buyurtmalar, oflayn kassalar, fiskal xatolar. Kechikkan buyurtmada ovqatxonaga qo'ng'iroq qiladi yoki buyurtmani bekor qilib, pulni qaytarishni so'raydi |
| **Yordam** (support) | Shikoyatlar qutisi: mijoz va ovqatxona javobini ko'radi, hal qiladi; mijoz kartasidan buyurtmalar va qaytarishlar tarixini ko'radi |
| **Savdo / ulash** | Yangi arizalarni ko'rib chiqadi, hujjatlarni tekshiradi, menyu kiritishga yordam beradi, tarif biriktiradi, "ishga tushirish" ro'yxatini yopadi |
| **Moliya** | Payout so'rovlarini tasdiqlaydi, hisob-kitob xatolarini qayta urinadi, qarzdorlarni kuzatadi, oy oxirida hisob-fakturalar va daromad hisobotini chiqaradi |
| **Rahbar** (ega) | Bosh sahifadan: GMV, komissiya, MRR, yangi va ketgan ovqatxonalar, eng yaxshi va xavfdagi mijozlar |

## 4. Boshqaruv markazi bo'limlari

Hamma joyda: **umumiy qidiruv** (buyurtma kodi, telefon, ovqatxona nomi, STIR bo'yicha, `Ctrl+K`), har bir ro'yxatda
filtr va Excel'ga eksport, har bir amal sabab bilan jurnalga yoziladi.

### 4.1. Bugun
- Bugungi GMV, buyurtmalar soni, komissiya va obuna daromadi, kechagi kun va o'tgan hafta bilan solishtirma.
- **Diqqat talab qiladi** ro'yxati: qabul qilinmagan (5 daqiqadan ko'p), kechikkan, kuryersiz buyurtmalar; ish vaqtida
  oflayn bo'lgan kassalar; yiqilgan fiskal cheklar; hisob-kitob xatolari; yangi arizalar; muddati o'tgan
  hisob-fakturalar; tizim ogohlantirishlari. Har bir qator bir bosishda kerakli kartaga olib boradi.
- Viloyatlar bo'yicha qisqa ko'rinish (buyurtmalar, faol ovqatxonalar).

### 4.2. Buyurtmalar (marketpleys)
- Barcha ovqatxonalar bo'yicha jonli ro'yxat (real vaqtda yangilanadi), holat, kanal, viloyat, ovqatxona bo'yicha filtr.
- Kechikish chegaralari (SLA) serverda hisoblanadi va sozlanadi: qabul qilish, tayyorlash, yetkazish.
- Buyurtma kartasi: holatlar tarixi, taomlar, to'lov va qaytarishlar, kuryer, mijoz, fiskal chek.
- Aralashish: bekor qilish, pulni qaytarish (moliya tasdig'i bilan), holatni tuzatish, ovqatxonaga yoki mijozga
  xabar yuborish — har biri sabab bilan.
- Ovqatxona sifati ko'rsatkichlari: qabul qilish ulushi, o'rtacha tayyorlash vaqti, bekor qilish ulushi, reyting.

### 4.3. Ovqatxonalar — B2B mijozlar
- **Ulash jarayoni (pipeline):** ariza → tekshiruv (STIR, yuridik nom, bank hisobi, hujjatlar) → menyu (rasm va
  narxlar) → qurilmalarni ulash → o'qitish → sinov → **faol**. Har bir bosqichda mas'ul xodim va muddat; kechikkan
  arizalar ajratib ko'rsatiladi. Ovqatxona ariza qoldirishi uchun oddiy forma (Telegram bot yoki sayt orqali).
- **360° karta:** profil va filiallar, holat tarixi (`StoreStatusLog`), aloqa shaxslari, tarif va obuna, qurilmalar,
  fiskal holat, balans va qarz, payoutlar, buyurtmalar va sifat ko'rsatkichlari, shikoyatlar, jurnal.
- **Sog'liq bahosi:** buyurtmalar trendi, oflayn qurilmalar, fiskal xatolar, qarz, shikoyatlar, tizimga kirish
  chastotasi asosida "yaxshi / e'tibor kerak / ketish xavfi". Xavfdagi mijozlar ro'yxati.
- **CRM-lite:** izohlar, vazifalar va eslatmalar ("payshanba qo'ng'iroq qilish"), keyingi aloqa sanasi.
- Amallar: to'xtatish yoki faollashtirish (sabab bilan), komissiya va kredit limiti, ko'rsatish sozlamalari
  (premium, tavsiya etilgan), taklif havolasini yangilash, egasiga xabar yuborish. **Egasi nomidan kirish yo'q**
  (egasi qarori, 28.10.2026): yordam xodimi ovqatxona ma'lumotlarini 360° kartadan ko'radi, sozlashni egasi o'zi
  qiladi.
- Ommaviy e'lon: barcha yoki tanlangan ovqatxona egalariga Telegram xabar (texnik ishlar, yangilik).

### 4.4. POS va obunalar
- Obunalar: sinov, faol, qarzdor, bekor; sinov muddati 3 kunda tugaydiganlar; tarif almashtirish va bekor qilish.
- Hisob-fakturalar va to'lov holati; qarzni eslatish tartibi (dunning).
- **Qurilmalar:** onlayn yoki oflayn (oxirgi aloqa vaqti), ilova versiyasi, turi (kassa, KDS, ofitsiant), bekor qilish;
  eski versiyadagi qurilmalar ro'yxati.
- Smenalar va kassa farqlari, majburan yopilgan smenalar.
- Fiskal cheklar: yiqilgan va kutilayotganlar, sababi, qayta yuborish; provayder bo'yicha xatolar soni.
- Oflayn sinxron xatolari va ularni hal qilish.

### 4.5. Moliya
- GMV, komissiya (kanal bo'yicha), obuna daromadi, MRR va ARR grafiklari.
- Ovqatxonalar balansi va qarzi, kredit limitidan oshganlar.
- Payout so'rovlari navbati: tasdiqlash yoki rad etish.
- **Payoutdan ushlab qolish (netting, egasi qarori 28.10.2026):** RIZQIM yig'gan puldan (Payme, Click, keshbek)
  ovqatxonaga pul o'tkazishdan oldin uning qarzi (obuna hisob-fakturalari va naqd buyurtmalar komissiyasi) avval
  ushlab qolinadi, qolgani o'tkaziladi. Payout kartasida "Hisoblangan — Ushlab qolingan qarz — O'tkaziladi" qatorlari;
  har bir ushlash ledger'da alohida yozuv (qaysi hisob-faktura yoki komissiya yopildi). 2-to'lqinda qurildi
  (P4-23, `NettingService`): payoutda va har bir platforma to'lovida (keshbek, Click, Payme) qarz avval yopiladi.
- Balans to'ldirishlar (Click, Payme), hisob-kitob xatolari va qayta urinish.
- **Qo'lda tuzatish** (adjustment): sabab va hujjat bilan; belgilangan summadan katta tuzatishni ikkinchi xodim
  tasdiqlaydi.
- Oylik hisobot: Rizqim daromadi (komissiya + obuna), ovqatxonalar bo'yicha; Excel eksport.

### 4.6. Mijozlar va yordam
- Foydalanuvchilar: mijozlar, kuryerlar, ovqatxona xodimlari; mijoz kartasi (buyurtmalar, qaytarishlar, keshbek balansi,
  shikoyatlar); bloklash va sessiyalarni yopish.
- Shikoyatlar qutisi: holat, javob, hal qilish, tayyor javoblar.
- Shubhali holatlar: ko'p bekor qilish, promo-kodni suiiste'mol qilish.

### 4.7. Marketing
- Bannerlar va aksiyalar, promo-kodlar (ishlatilish statistikasi), kategoriyalar va ularning tartibi.

### 4.8. Monitoring
- Tizim holati: ma'lumotlar bazasi, Redis, navbatlar, scheduler, Reverb, oxirgi backup vaqti.
- Yiqilgan fon vazifalari (failed jobs): ko'rish, qayta urinish, o'chirish.
- Sentry'dagi oxirgi xatolar (havola bilan).
- **Ogohlantirish qoidalari:** xatolar ko'payishi, navbat to'planishi, ish vaqtida oflayn kassa, fiskal xatolar,
  hisob-kitob xatosi, backup eskirishi. Har biri markazda saqlanadi va Telegram guruhiga yuboriladi; kim ko'rgani va
  hal qilgani belgilanadi.

### 4.9. Tizim
- Sozlamalar (SMS, to'lov tizimlari — maxfiy kalitlar hech qachon to'liq ko'rsatilmaydi), viloyatlar va tumanlar,
  feature flag'lar, tariflar katalogi, SLA chegaralari.
- **Jamoa:** RIZQIM xodimlari, rollar, 2FA holati, oxirgi kirish.
- **Harakatlar jurnali:** kim, qachon, qaysi ovqatxona yoki buyurtmada nima qildi; o'zgartirib bo'lmaydi.

### 4.10. Integratsiyalar
- **Ulanishlar:** ovqatxona yoki filial bo'yicha tashqi tizim (iiko, Alipos, Yandex Eats, Uzum Tezkor, Partner API),
  yo'nalish, holat va sog'liq (oxirgi so'rov, oxirgi webhook, xatolar soni).
- **Hodisalar jurnali:** so'rov va javoblar, urinishlar, "qayta yuborish" tugmasi.
- **Menyu xaritasi:** tashqi taom ↔ RIZQIM taomi, bog'lanmagan taomlar, mos kelmay qolganlar haqida ogohlantirish.
- **Qotib qolgan buyurtmalar:** yuborilgan, lekin tashqi tizim qabul qilmagan — "Bugun → Diqqat talab qiladi"ga ham tushadi.
- **Hamkor ilovalar:** Partner API klientlari, sinov yoki ishchi kalitlar, tasdiqlash holati (kalitlar to'liq ko'rsatilmaydi).
- **Agregator solishtirishi:** Yandex va Uzum buyurtmalari va komissiyasini hisobotlar bilan solishtirish.

Bu bo'limning to'liq ishlashi 5-bosqichdagi ulagichlar bilan keladi; 4-bosqichda ekran joyi va ma'lumot modeli tayyorlanadi.

## 5. Jamoa rollari

| Rol | Ruxsat |
|---|---|
| Superadmin | Hammasi: jamoa, rollar, tizim sozlamalari |
| Operator | Bugun, buyurtmalar (aralashish bilan), ovqatxonalarni ko'rish, monitoring |
| Yordam | Shikoyatlar, foydalanuvchilar, buyurtmalarni ko'rish; pul qaytarishni so'raydi (tasdiqni moliya beradi) |
| Moliya | Moliya, obunalar va hisob-fakturalar, payout tasdiqlash, qo'lda tuzatish, hisobotlar |
| Savdo / ulash | Arizalar, ulash jarayoni, ovqatxona kartasi, tarif biriktirish |
| Faqat ko'rish | Hamma bo'limni ko'radi, o'zgartira olmaydi |

Telefon raqamlari va karta raqamlari ruxsatga qarab qisman yashiriladi; shaxsiy ma'lumotni kim ochib ko'rgani
jurnalga yoziladi.

## 6. Billing v2 (egasi tasdiqlagan narxlar, 24.10.2026)

| Tarif | Oylik | Yillik (12 oy = 10 oy) | Ichida |
|---|---|---|---|
| Start | 149 000 so'm | 1 490 000 | zal, xona puli, choy-non, smena, Z, RIZQIM buyurtmalari, 1 kassa |
| Asosiy | 249 000 so'm | 2 490 000 | + bron va bo'nak, nasiya, KDS, xizmat haqi; 1 kassa + 1 oshxona ekrani |
| Pro | 449 000 so'm | 4 490 000 | + filiallar hisoboti, keyin Yandex/Uzum buyurtmalari va banket; 2 kassa + 1 oshxona ekrani |

- Qo'shimcha kassa 59 000, qo'shimcha oshxona ekrani 29 000 so'm/oy; ofitsiant telefonlari cheklanmagan va bepul.
- Sinov 14 kun. Tarifda yo'q funksiya kassada va hamkor panelida "Asosiy tarifda bor" deb ko'rsatiladi.
- Komissiya kanal bo'yicha: RIZQIM kuryeri 10%, ovqatxona o'zi yetkazsa 10%, olib ketish 10%, zal (POS) 0%.
- O'tgan oyda 1 mln so'mdan ko'p komissiya to'lagan ovqatxonaga keyingi oy POS asosiy narxi 50% arzon.
- Obuna to'lovi: hisob-faktura ovqatxona qarziga qo'shiladi (hozirgidek) va RIZQIM yig'gan puldan avtomatik
  ushlab qolinadi (4.5, netting). Onlayn buyurtmasi yo'q, faqat POS ishlatadigan ovqatxona Click/Payme orqali
  balansini to'ldiradi yoki hisob raqamiga o'tkazadi (moliya qo'lda belgilaydi).
- To'lanmasa (taklif, egasi tasdiqlashi kerak — 12-bo'lim, 5): to'lov muddatidan keyin 1, 3 va 7-kunlari eslatma
  (Telegram va hamkor paneli), 7 kundan keyin yangi sozlamalar va tarifda yo'q funksiyalar yopiladi. **Kassa hech
  qachon to'lov olish va chek chiqarishdan to'xtatilmaydi.**
- Mavjud do'konlar yangi tariflarga xavfsiz o'tkaziladi (hech kimning ishi to'xtamaydi).

## 7. Texnik yechim

- **Alohida web ilova** `platform/admin` (Next.js, hamkor paneli bilan bir xil texnologiya), alohida manzilda
  (`admin.<domen>`). Umumiy UI komponentlari hamkor panelidan `packages/ts/ui` paketiga ajratiladi, ikkala ilova
  ham undan foydalanadi.
- **Admin API** `/api/v1/admin/*`: alohida token turi, jamoa ruxsatlari bo'yicha middleware, har bir o'zgartirish
  avtomatik jurnalga yoziladi, pul amallari idempotent. OpenAPI va TS klient avtomatik yaratiladi.
- **Kirish:** email va parol + 2FA (TOTP ilova), sessiya muddati, muhim amallar oldidan qayta tasdiq, ixtiyoriy IP
  cheklovi.
- **Tezkor ko'rsatkichlar:** bosh sahifa raqamlari xotirada hisoblanmaydi — kunlik va soatlik yig'ma jadvallar
  fon vazifasida yangilanadi.
- **Real vaqt:** `platform.ops` yopiq kanali (Reverb) orqali yangi buyurtma, muammo va ogohlantirishlar.
- **Ma'lumot joylashuvi:** 27.03.2026 dan (ORQ-1125) faqat biometrik, genetik va aloqa abonentlari ma'lumotlarini
  O'zbekistonda saqlash majburiy; ism, telefon, manzil va buyurtmalar chet elda ham saqlanishi mumkin, lekin buning
  uchun kerakli ro'yxatlar hali qabul qilinmagan va chetga uzatish rozilik talab qiladi. Rizqim soliq API'sidan
  foydalansa yoki "Marketpleys" sifatida ro'yxatdan o'tsa, server va IP O'zbekistonda bo'lishi shart. Shuning uchun
  production va staging'ni O'zbekistondagi serverda joylashtirish tavsiya qilinadi.
- **Integratsiyalar uchun asos hozirdan:** `integration_connections`, `integration_events`, `external_refs`
  jadvallari va buyurtmada `fiscalized_by` maydoni (chekni kim chiqargan: joy kassasi, to'lov tizimi yoki agregator)
  shu bosqichda loyihalanadi, keyingi bosqichdagi ulagichlar ularga quriladi
  (`docs/research/reports/POS va agregator integratsiyalari.md`).

## 8. Eski paneldan o'tish

Eski paneldagi har bir imkoniyat yangi markazda o'z joyiga ega bo'lmaguncha eski panel o'chirilmaydi. P4-32 (28.10.2026)
da `app/Filament/**` kodi qatorma-qator o'qilib tekshirildi. **Holat**: **Bor** — yangi joyi oldindan bor edi;
**Yangi joyi** — P4-32 da qo'shildi; **Qasddan olib tashlandi** — sababi bilan.

| Eski panel | Yangi markazda | Holat |
|---|---|---|
| Restoranlar (ro'yxat, yaratish, tahrirlash, filiallar, balans to'ldirish, Telegram havola, egasi sifatida kirish) | Ovqatxonalar | Bor; to'lov hisobi va zaxira, egasining kirish raqami — Yangi joyi; egasi sifatida kirish, o'chirish — Qasddan olib tashlandi |
| Buyurtmalar (yashirin ro'yxat), do'kon panelidagi qaytarish | Buyurtmalar | Bor |
| Foydalanuvchilar, E'tirozlar | Mijozlar va yordam | Bor; ixtiyoriy foydalanuvchini yaratish/tahrirlash/o'chirish — Qasddan olib tashlandi |
| Moliya dashboard, balans to'ldirish tarixi, yechib olish so'rovlari, Rizqim daromadi | Moliya | Bor |
| Tarif rejalari, do'kon obunalari, hisob-fakturalar | POS va obunalar | Bor; tarif yaratish/o'chirish — Qasddan olib tashlandi |
| Aksiyalar/bannerlar, promo-kodlar, kategoriyalar | Marketing | Bor |
| Viloyatlar, to'lov tizimlari, tizim sozlamalari, feature flag'lar, harakatlar jurnali | Tizim | Bor; to'lov tizimini o'chirish va sinov rejimi endi buyurtma oqimida ishlaydi — Yangi joyi |
| Qurilmalar | POS va obunalar | Bor |
| Dashboard vidjetlari | Bugun, Ko'rsatkichlar, Moliya | Bor |
| Ovqatxona egasi paneli `/admin` | Hamkor paneli (`partner/web`) | Bor; harakatlar jurnali, Telegram guruh havolasi, o'z kassa kalitlari, «Mening PIN kodim» — Yangi joyi |

Egasining roziligi (28.10.2026) bilan ikkala Filament panel (`/superadmin` va `/admin`) 3-to'lqinda (P4-33) o'chirildi:
`app/Filament/**`, panel providerlari, Filament ko'rinishlari va aktivlari (`public/{css,js,fonts}/filament`),
`filament/filament` paketi (composer.lock'dan 30 paket: Filament, Livewire, Blade Icons va ularning bog'liqliklari),
faqat Filament ishlatgan policy'lar (`Branch`, `BranchProductVariant`, `Category`, `Product`, `Store`, `User` —
`OrderPolicy` qoldi), `App\Services\Ops\*` va `App\Domain\Ops\*`, `Order` va `ProductVariant` dagi `ops:*` kesh
hooklari, `User` dagi `FilamentUser` / `HasTenants` / `canAccessPanel`. 2FA kaliti va zaxira kodlari o'sha ustun va
cast'larda `User` ning o'z kodi bilan saqlanadi (ilgari o'rnatilgan 2FA ishlayveradi). Backend'ning `/` manzili
`PARTNER_WEB_URL` ga yo'naltiradi (bo'sh bo'lsa 404). `/docs/api` endi faqat local/testing va `API_DOCS_PUBLIC=true`
bilan ochiladi (superadmin'ning Filament sessiyasi yo'q). Filament orqali ishlagan testlar o'chirildi yoki API'ga
ko'chirildi (xodim kirish raqami xavfsizligi, do'kon yaratish yo'li, buyurtma guruhlari, hudud GeoJSON, 2FA saqlanishi).

### 8.1. `/superadmin` — batafsil

Ekranlar boshqaruv markazida (`platform/admin`), API `/api/v1/admin/*` (docs/API.md «Admin API»).

| Filament (klass → amal) | Yangi joyi (ekran · API) | Holat |
|---|---|---|
| `GlobalStoreResource` ro'yxat (nom, holat, yuridik nom; qidiruv) | `/stores` · `GET /admin/stores` (holat, viloyat, sog'liq, tarif, qarz filtrlari) | Bor |
| `CreateGlobalStore` (3 bosqichli ustoz: do'kon, ega, birinchi filial) → `StoreProvisioner` | `/stores/applications` → ariza → «Do'kon yaratish» · `POST /admin/store-applications` + `…/{uuid}/convert` (o'sha `StoreProvisioner`) | Bor |
| `EditGlobalStore` / `GlobalStoreForm` — holat, `is_active` | `/stores/{id}` «To'xtatish» / «Faollashtirish» · `POST /admin/stores/{id}/suspend|activate` | Bor |
| — `commission_rate` | `/pos?tab=subscriptions` komissiya · `PUT /admin/billing/stores/{id}/commission` (`flat_rate`, kanal stavkalari) | Bor |
| — `credit_limit` | `/stores/{id}` «Kredit limiti» · `PUT /admin/stores/{id}/credit-limit` | Bor |
| — `is_premium`, `is_featured` | `/stores/{id}` «Ko'rsatish sozlamalari» · `PUT /admin/stores/{id}/display` | Bor |
| — `min_payout_reserve`, `payment_account_type` | `/stores/{id}` «To'lov hisobi» · `PUT /admin/stores/{id}/payment-account` (stores.manage, step-up, sabab; kutilayotgan onlayn to'lov bo'lsa 409 `payments_in_flight`) | Yangi joyi |
| — `settlement_type` | — | Qasddan olib tashlandi: hech bir kod o'qimaydi |
| — `payment_settings.delivery_fee`, `active_payment_methods` | Hamkor paneli `/settings` (egasi) · `POST /owner/settings`; platforma bo'yicha o'chirish — `/system?tab=payments` | Bor (egasi o'zi; egasi nomidan kirish yo'q qarori) |
| — nom, telefon, manzil, tavsif | Hamkor paneli `/settings` | Bor (egasi o'zi) |
| — Telegram bot havolasi (`start=store_<uuid>`) va qo'lda `telegram_admin_chat_id` | Havola: hamkor paneli `/settings` «Telegram guruhi» · `GET /owner/settings` → `telegram.group_link`; markaz kartasida `telegram.store_chat_linked` | Yangi joyi; qo'lda chat ID — Qasddan olib tashlandi: botdagi egasi/menejer tekshiruvini chetlab o'tardi |
| Jadval amali «Telegram Link» (egasining taklif tokeni) | `/stores/{id}` «Telegram havola» · `POST /admin/stores/{id}/telegram-link` (egasiga SMS) | Bor |
| Jadval amali «To'lov qabul qilish (Top Up)» → `LedgerService::reduceDebt`, to'rt ko'z | `/finance?tab=adjustments` «Qo'lda tuzatish» (qarzni kamaytirish, 1 mln dan ikki xodim) · `POST /admin/finance/adjustments` | Bor |
| Jadval amali «Login as Owner» | — | Qasddan olib tashlandi: egasi qarori (12-bo'lim) |
| `DeleteAction`, `DeleteBulkAction` | — | Qasddan olib tashlandi: pul tarixi bor do'konni o'chirib bo'lmaydi, «To'xtatish» bor |
| `BranchesRelationManager` (filial yaratish/tahrirlash/o'chirish, `BranchDeletionGuard`) | Hamkor paneli `/branches` · `/owner/branches` (o'sha `BranchService::referencesRefusal`); markaz kartasi «Filiallar» faqat ko'radi | Bor (egasi o'zi) |
| `GlobalOrderResource` (bosqichlar tablari, kechikish belgilari, ko'rish) | `/orders`, `/orders/{uuid}` · `GET /admin/orders`, SLA, aralashuvlar | Bor |
| `GlobalUserResource` ro'yxat, rol filtri, buyurtmalar soni, LTV, oxirgi buyurtmalar | `/customers?tab=users`, `/users/{id}` · `GET /admin/users`, `/users/{id}` | Bor |
| — yaratish (har qanday rol, kuryer turi), tahrirlash (`saveUser` → `loginPhoneChanged`), o'chirish | Xodimlar: hamkor paneli `/staff` (`StaffAccountService`); egalar: ariza → convert; jamoa: `/team`; mijozlar: o'zlari | Qasddan olib tashlandi: markaz hech kimning profilini tahrirlamaydi; bloklash va sessiyalarni yopish bor |
| — «SMS bilan kirishni yoqish» (`StaffPhoneLoginService::vouch`) | Ega uchun: `/stores/{id}` «Kirish raqami» · `PUT /admin/stores/{id}/owner-login-phone` (stores.impersonate, step-up, sabab; eski raqam sessiyalari yopiladi); boshqa xodimlar: hamkor paneli `/staff` | Yangi joyi |
| — `courier_type` = Rizqim kuryeri | Ovqatxona darajasida `delivery_courier` (`PUT /admin/billing/stores/{id}/commission`) | Qasddan olib tashlandi: RIZQIM kuryer tarmog'i keyingi bosqich (11-bo'lim) |
| — «Telegram invite link» (har qanday foydalanuvchi) | Xodim: hamkor paneli taklif havolasi; ega: «Telegram havola» | Bor |
| `ComplaintResource` (holat, hal qilish izohi) | `/customers?tab=complaints` · `/admin/complaints*` (javob, tayyor javoblar, hal qilish) | Bor |
| `CategoryResource` (ota, rasm, tartib, faol, o'chirish) | `/marketing?tab=categories` · `/admin/marketing/categories*` | Bor; o'chirilganini tiklash/butunlay o'chirish — Qasddan olib tashlandi (o'chirish step-up bilan, kerak bo'lsa qayta yaratiladi) |
| `PromoResource` (banner, ovqatxona/mahsulot, tartib) | `/marketing?tab=banners` · `/admin/marketing/promos*` | Bor |
| `PromoCodeResource` | `/marketing?tab=codes` · `/admin/marketing/promo-codes*` | Bor |
| `RegionResource`, `DistrictResource`, `DistrictsRelationManager` | `/system?tab=locations` · `/admin/system/regions*`, `/districts*` | Bor |
| `SettingResource` (SMS: drayver, Eskiz) | `/system?tab=settings` · `/admin/system/settings*` (maxfiy qiymat faqat oxirgi 4 belgi) | Bor |
| `PaymentProviderResource` (faol, kalitlar) | `/system?tab=payments` · `/admin/system/payment-providers*` | Bor; P4-32: `is_active` va `mode` buyurtma oqimida ishlaydi (pastda) — Yangi joyi; yaratish/o'chirish/ikonka — Qasddan olib tashlandi (C3: yangi provayder kodsiz ishlamaydi) |
| `FeatureFlags` sahifasi (ovqatxona × flag, «Standartga qaytarish») | `/system?tab=flags` · `/admin/system/feature-flags*` (`FeatureFlagAdmin`, Pennant) | Bor |
| `GlobalAuditLogResource` | `/audit` · `GET /admin/audit-logs` | Bor |
| `GlobalDeviceResource` (filtrlar, «O'chirish» → `DeviceService::revoke`) | `/pos?tab=devices` · `/admin/pos/devices*` | Bor |
| `PayoutRequestResource` / `EditPayoutRequest` (holat → `PayoutRequest` hook → `PayoutService::complete`) | `/finance?tab=payouts` · `POST /admin/finance/payouts/{id}/approve|reject` | Bor |
| `StoreTopupResource` | `/finance?tab=topups` · `GET /admin/finance/topups` | Bor |
| `TariffPlanResource` (tahrirlash) | `/pos?tab=plans` · `PUT /admin/billing/plans/{code}` | Bor; yaratish/o'chirish — Qasddan olib tashlandi: katalog egasi tasdiqlagan (6-bo'lim) |
| `StoreSubscriptionResource` («Tarif biriktirish», «Tarifni o'zgartirish», «Bekor qilish») | `/pos?tab=subscriptions` · `/admin/billing/stores/{id}/subscription*` | Bor |
| `SubscriptionInvoiceResource` («To'landi», «Bekor qilish», to'rt ko'z) | `/pos?tab=invoices` · `POST /admin/pos/invoices/{uuid}/paid|void` | Bor |
| `RevenueReport` sahifasi | `/finance?tab=report` · `GET /admin/finance/reports/monthly` (+ Excel) | Bor |
| `FinanceDashboard` (`FinanceStats`, `CommissionRevenueChart`, `TopRestaurantsTableWidget`) | `/finance` xulosasi, `/metrics` (GMV va komissiya oylar bo'yicha), oylik hisobotning «Ovqatxonalar» qismi | Bor |
| `Dashboard` (`PlatformOverviewWidget`, `PlatformOrdersChart`, `GlobalGmvWidget`) | `/today`, `/metrics` | Bor |
| Kirish: `CustomLogin`, `PlatformAppAuthentication` (TOTP) | `/login` · `/admin/auth/*` (o'sha `TwoFactorService`) | Bor |

### 8.2. Ovqatxona egasi paneli `/admin` — batafsil

Ekranlar hamkor panelida (`partner/web`), API `/api/v1/owner/*`, `/staff/*`, `/pos/*`.

| Filament (klass → amal) | Yangi joyi (ekran · API) | Holat |
|---|---|---|
| `Dashboard` (`StoreBalanceWidget`, `WarRoomUrgentZone`, `StatsOverview`, `OrdersChart`, `LiveActivityFeed`, `TopProductsChart`) | `/dashboard` · `/owner/analytics`, `/staff/orders` | Bor |
| `OrderResource` (qabul, tayyorlash, kuryer bilan yuborish, yakunlash, bekor/rad sabab bilan) | `/orders` (jonli doska) · `/staff/orders/*`, `/orders/{uuid}/assign-courier` | Bor |
| — «Qaytarish» (faqat superadmin) | Markaz `/orders/{uuid}` → qaytarish so'rovi va tasdiq · `/admin/orders/{uuid}/refund-requests`, `/admin/refund-requests/*` | Bor |
| — «Mark Cash Collected» (naqd to'lovni `paid` qilish) | — | Qasddan olib tashlandi: do'konga tegishli naqd pulning `payment_status`i hech bir hisob-kitobga ta'sir qilmaydi; kassa (POS) to'lovlari o'z yo'lida |
| — `EditOrder` o'chirish/tiklash | — | Qasddan olib tashlandi: buyurtma tarixi o'chirilmaydi |
| `ProductResource` (+ `CreateProduct`/`EditProduct` → `MenuImageService::queueThumbnails`) | `/menu`, `/menu/{id}` · `/owner/products*` (rasm `…/image` o'sha servis bilan) | Bor; o'chirilgan mahsulotni tiklash — Qasddan olib tashlandi |
| `ModifierGroupResource` (store_id majburiy) | `/menu/groups/*` · `/owner/modifier-groups*` | Bor |
| `StopListResource` | `/stoplist` · `/owner/stop-list*` | Bor |
| `MenuBatchResource` (ochish, tuzatish, yopish) | `/stoplist/batches` · `/owner/batches*` | Bor |
| `BranchResource` (`BranchDeletionGuard`) | `/branches` · `/owner/branches*` | Bor |
| `DeliveryZoneResource` | `/zones` · `/owner/delivery-zones*` | Bor |
| `DeviceResource` (nomini o'zgartirish, o'chirish, ulash kodi) | `/settings` «Qurilmalar» · `/owner/devices*` | Bor |
| `EmployeeResource` (yaratish + taklif, tahrirlash, `setPin`/`resetPin`, `vouchLoginPhone`) | `/staff` · `/owner/staff*` (`StaffAccountService`, `StaffPinService`) | Bor |
| — `ManageEmployees` «Mening PIN kodim» | `/staff` «Mening PIN kodim» · `PUT /owner/staff/{o'z id}/pin` | Yangi joyi |
| `AuditLogResource` (harakat nomlari, «O'zgarish» matni, filtrlar) | `/audit` «Harakatlar jurnali» · `GET /owner/audit-logs` (nomlar uz/ru/en hamkor paneli matnlarida) | Yangi joyi |
| `StaffPermissions` (rol × ruxsat, standartga qaytarish, jurnal) | `/permissions` · `PUT /owner/permissions` | Bor |
| `StoreSettings` — asosiy ma'lumot, ish vaqti, yetkazish, olib ketish, to'lov usullari | `/settings` · `POST /owner/settings` | Bor |
| — logo, banner | Mini App «Sozlamalar» (ega) · `POST /owner/settings/upload` | Bor |
| — Telegram bot havolasi | `/settings` «Telegram guruhi» · `GET /owner/settings` → `telegram` | Yangi joyi |
| — o'z hisobidagi Click/Payme kalitlari (`own_account`) | `/settings` «… o'z kassangiz kalitlari» (maxfiy kalit faqat yoziladi) · `POST /owner/settings` | Yangi joyi |
| — `telegram_admin_chat_id` qo'lda | — | Qasddan olib tashlandi (yuqoridagi sabab) |
| `EditStoreProfile` (tenant profili) | `/settings` | Bor |
| `StoreFinance` (balans, kartadan to'ldirish, pul yechish) | `/finance` · `/owner/finance*`, `/owner/finance/top-up`, `/owner/payouts` | Bor |
| `Payments` (`PaymentsStatsWidget`, `PaymentsRecentWidget`) | `/finance` «To'lovlar» · `/owner/payments` | Bor |
| `SubscriptionBilling` | `/billing` · `/owner/subscription`, `/owner/invoices` | Bor |
| `Analytics` (`AnalyticsHeroChart`, `AnalyticsStatsWidget`, `RevenueChart`, `DailyOrdersChart`) | `/reports` · `/owner/reports/*` | Bor |
| `CustomerRetentionWidget` (yangi va qaytgan mijozlar) | — | Qasddan olib tashlandi: faqat ko'rsatkich; kerak bo'lsa `/reports`ga qo'shiladi (ochiq taklif) |
| `Staff`, `Inventory` sahifalari va vidjetlari (`StaffStats`, `StaffPresence`, `InventoryStats`, `InventoryLowStock`) | — | Qasddan olib tashlandi: menyuda yo'q edi (`shouldRegisterNavigation = false`); ombor 11-bo'limda |
| `TelegramBindWidget`, `ManagerOrdersOverviewWidget`, `StoreSalesOverviewWidget`, ledger/hamyon vidjetlari | Ega Telegrami: markaz «Telegram havola»; qolganlari `/dashboard`, `/finance` | Bor |
| Kirish: `CustomLogin` (email + parol) | `/login` (SMS kod) | Bor |

### 8.3. Faqat Filament ichida bo'lgan mantiq va uning yangi joyi (P4-33 da bajarildi)

| Mantiq | Qayerga ko'chdi / holati |
|---|---|
| `CreateGlobalStore::handleRecordCreation` | `App\Services\Admin\Stores\StoreProvisioner::create` (P4-22 da ko'chirilgan) |
| `GlobalStoresTable` «Top Up» to'rt ko'z tekshiruvi | `AdjustmentService::needsSecondApproval` + Moliya «Qo'lda tuzatish» |
| `GlobalStoresTable` / `GlobalUserResource` Telegram taklif tokeni | `StoreActions::regenerateTelegramLink`; xodimlar `StaffAccountService::create` |
| `GlobalUserResource::saveUser` (telefon o'zgarsa `loginPhoneChanged`) va «SMS bilan kirishni yoqish» | `StoreActions::setOwnerLoginPhone` → `StaffPhoneLoginService::vouch` (audit + sessiyalarni yopish) |
| `GlobalStoreForm` `min_payout_reserve`, `payment_account_type` | `StoreActions::setPaymentAccount` |
| `GlobalStoreForm` / `StoreSettings` Telegram havola matni | `OwnerSettingsController::index` → `telegram.group_link` |
| `FeatureFlags::table` (Pennant activate/deactivate/forget) | `App\Services\Admin\System\FeatureFlagAdmin` |
| `RevenueReport` | `RevenueReportService` / `MonthlyRevenueReport` (Moliya hisoboti) |
| `EditPayoutRequest` (DomainException → Halt) | `PayoutRequest` modeli hooki + `PayoutService` (admin API to'g'ridan-to'g'ri) |
| `SubscriptionInvoiceResource` void to'rt ko'z | `AdminPosInvoiceController` + `SubscriptionService::voidInvoice` |
| `StaffPermissions::toggle` (+ `permissions.changed` jurnali) | `StaffAccessController::updatePermission` |
| `ManageEmployees` «myPin» | `StaffAccessController::setPin` (o'z id bilan) + hamkor paneli |
| `CreateProduct::afterCreate`, `EditProduct::afterSave` (thumbnail navbati) | Menyu API'si `MenuImageService` orqali |
| `CreateModifierGroup`/`CreateDeliveryZone` (`store_id` majburlash) | Tegishli `/owner/*` controllerlar |
| `AuditLogResource::actionLabels()` / `describe()` | Hamkor paneli `src/i18n/sections/audit.ts`, `components/audit/AuditView.tsx`; markaz o'z matnlari bilan |
| `StoreSettings::unlessUnavailable` | `Store::isPaymentMethodAvailable` / `unavailablePaymentMethods` (API allaqachon shunday) |
| `OrderResource` «collectCash» | Qasddan olib tashlandi (8.2) |
| `App\Filament\Support\StorePanelScope` — `App\Services\Ops\OpsContext` undan foydalanadi | `App\Services\Ops\*` (OpsContext, DelayDetection, KitchenLoad, InventoryVelocity, PaymentInsight) faqat egasi paneli vidjetlarida ishlatilardi: P4-33 ularni (`App\Domain\Ops\*` bilan), `Order::boot()` dagi `OpsContext::forgetOrderMetrics` va `ProductVariant::boot()` dagi `ops:*` kesh hooklarini o'chirdi |
| `MenuPanelAccess`, `BranchDeletionGuard` | Faqat Filament uchun edi (P4-33 da o'chirildi); API `PermissionService` va `BranchService::referencesRefusal` dan foydalanadi |
| Panel providerlari | Faqat panel sozlamasi va `filament.custom-css` render hooki; jadval (schedule), observer yoki listener ro'yxatga olinmaydi |
| `url('/admin')` — to'lovdan qaytish manzili (`PaymentLinkService`, `OwnerFinanceController`) | `PaymentProviderSwitch::orderReturnUrl()` (Mini App, `TELEGRAM_WEBAPP_URL`) va `topupReturnUrl()` (hamkor paneli `/finance`, yangi `PARTNER_WEB_URL`) |
| `routes/web.php` `/` → `/superadmin` yoki `/admin` | P4-33: `/` → `PARTNER_WEB_URL` (bo'sh bo'lsa 404) |
| `User` — Filament `InteractsWithAppAuthentication(Recovery)` (2FA kaliti, zaxira kodlari) | `User` ning o'z metodlari, o'sha `encrypted` / `encrypted:array` cast'lar va ustunlar; `UserTwoFactorStorageTest` ilgari yozilgan kalit va kod bilan kirishni tekshiradi |
| `ApiDocsServiceProvider` `viewApiDocs` gate (Filament sessiyasidagi superadmin) | P4-33: olib tashlandi; production'da `/docs/api` faqat `API_DOCS_PUBLIC=true` bilan (spetsifikatsiya `packages/api-spec/openapi.json` da) |
| `StaffPhoneLoginService::loginPhoneChanged` ning `$storeId` parametri (`GlobalUserResource` rol/telefon tahriri) | Endi chaqiruvchisi yo'q (parametr zarar qilmaydi); rol o'zgarganda vouched raqamni `User::booted` baribir o'chiradi |
| `openspout/openspout` faqat Filament orqali o'rnatilgan edi (Excel eksportlari unga tayanadi) | `composer.json`ga to'g'ridan-to'g'ri qo'shildi (`^4.32`, lock'dagi o'sha versiya) |

## 9. To'lqinlar

Har to'lqin — **ishlatsa bo'ladigan tayyor qism** (backend va web birga), bitta PR; siz merge qilganingizdan keyin
keyingisi boshlanadi.

```
Oldindan   P4-01 Ma'lum xatolar                                                   — TUGADI (PR #14)

To'lqin 1  "Kundalik nazorat"                                                     — TUGADI (PR #15)
           P4-11 Admin kirish, 2FA, jamoa rollari va ruxsatlari, jurnal; admin API asosi
           P4-12 Admin ilova qobig'i (platform/admin), umumiy UI paketi, umumiy qidiruv
           P4-13 Bugun · P4-14 Buyurtmalar · P4-15 Monitoring

To'lqin 2  "B2B mijozlar va pul"
           P4-21 Billing v2          P4-22 Ovqatxonalar (ulash va 360° karta)
           P4-23 Moliya (netting)    P4-24 POS va obunalar
           P4-25 Superadmin faqat boshqaruv markazi orqali

To'lqin 3  "To'liq almashtirish"
           P4-31 Mijozlar, yordam, marketing, tizim   P4-32 Moslik va e2e   P4-33 Qo'llanma, eski panellarni o'chirish
```

### 2-to'lqin: "B2B mijozlar va pul" — batafsil

Ish tartibi 1-to'lqindagidek: avval backend kelishuvi (endpointlar, ruxsatlar), keyin har bo'lim alohida agentda
(backend + web birga), oxirida ikki mustaqil review (xavfsizlik va pul to'g'riligi), so'ng bitta PR.

**P4-21 Billing v2** (backend asosi, qolganlar shunga tayanadi)
- Tarif katalogi 6-bo'limdagi narxlar bilan: Start, Asosiy, Pro; oylik va yillik davr (yillik = 10 oy narxi), 14 kun
  sinov; qo'shimcha kassa 59 000, qo'shimcha oshxona ekrani 29 000, ofitsiant telefonlari bepul.
- **Funksiya cheklovlari** (tarif → funksiyalar ro'yxati): backend har so'rovda tekshiradi, kassa, ofitsiant, KDS va
  hamkor paneli "Asosiy tarifda bor" deb ko'rsatadi. Kassa to'lov olish va chek chiqarish hech qachon yopilmaydi.
- Qurilmalar soni hisob-fakturaga kiradi (tarifdagi terminallardan ortig'i qo'shimcha narx bilan).
- Kanal komissiyasi: RIZQIM kuryeri 10%, o'z yetkazishi 10%, olib ketish 10%, zal 0% — buyurtma yaratilganda
  `commission_amount` shu qoidadan; ovqatxonaga alohida stavka berish mumkin (jurnal bilan).
- Chegirma qoidasi: o'tgan oyda 1 mln so'mdan ko'p komissiya → keyingi oy POS asosiy narxi 50% arzon (hisob-fakturada
  alohida qator).
- To'lanmagan hisob-faktura tartibi (dunning): 1, 3 va 7-kun eslatmalari (Telegram va hamkor paneli), keyin
  yangi sozlamalar yopiladi; to'langanda darhol ochiladi.
- Mavjud do'konlarni o'tkazish: hozirgi tarif → yangi tarif xaritasi, birinchi oy narxi o'zgarmaydi, buyruq
  (`--dry-run` bilan) va hisobot.

**P4-22 Ovqatxonalar**
- Ariza formasi (sayt va Telegram bot orqali): nom, format, shahar, egasi, telefon, STIR; ariza markazga tushadi.
- Ulash jarayoni (4.3): bosqichlar, mas'ul xodim, muddat, kechikkanlar ro'yxati; "ishga tushirish" ro'yxati
  (menyu, qurilmalar, fiskal, o'qitish, birinchi buyurtma).
- 360° karta: profil, filiallar, holat tarixi, aloqa shaxslari, tarif va obuna, qurilmalar, fiskal holat, balans va
  qarz, payoutlar, buyurtmalar va sifat, shikoyatlar, jurnal. Egasi nomidan kirish yo'q.
- Sog'liq bahosi va xavfdagi mijozlar ro'yxati; CRM-lite: izohlar, vazifalar, keyingi aloqa sanasi.
- Amallar (sabab, step-up va jurnal bilan): to'xtatish, faollashtirish, komissiya va kredit limiti, tarif
  biriktirish, egasiga xabar, ommaviy e'lon.
- Buyurtmalar filtrlari uchun ovqatxona va viloyat tanlash ro'yxati (1-to'lqinda ID bilan qolgan).

**P4-23 Moliya**
- Payout navbati: tasdiqlash yoki rad etish (`payouts.approve`, step-up, katta summada ikki kishi).
- **Netting** (4.5): payoutdan oldin qarz ushlanadi; Payme va Click pullari ham qarzni yopadi (hozir faqat keshbek).
  Har ushlash ledger'da alohida yozuv; payout kartasida "Hisoblangan — Ushlangan — O'tkaziladi".
- Balans to'ldirishlar (Click, Payme), hisob-kitob xatolari va qayta urinish.
- Qo'lda tuzatish: sabab va hujjat bilan; 12-bo'lim, 6-banddagi summadan kattasini ikkinchi xodim tasdiqlaydi.
- Oylik hisobot: RIZQIM daromadi (komissiya + obuna), ovqatxonalar bo'yicha; Excel eksport.
- 1-to'lqindan qolganlar: yetkazilgan buyurtma qisman qaytarilganda komissiya va hisob-kitobni ham qaytarish;
  Click qaytarish API'si (`payment/reversal`) bo'lsa — avtomatik qaytarish.

**P4-25 Superadmin faqat boshqaruv markazi orqali** (egasi qarori, 28.10.2026)
- Superadmin akkaunti Telegram yoki telefon orqali Mini App / hamkor paneli tokenini olmaydi; Mini App'dagi
  superadmin ekranlari va eski `/superadmin/*` JSON endpointlari olib tashlanadi.

**P4-24 POS va obunalar**
- Obunalar ro'yxati (sinov, faol, qarzdor, bekor), sinovi tugayotganlar, tarif almashtirish va bekor qilish.
- Hisob-fakturalar va to'lov holati, eslatmalar tarixi.
- Qurilmalar: onlayn yoki oflayn, ilova versiyasi, turi; eski versiyadagilar ro'yxati; qurilmani bekor qilish.
- Smenalar: kassa farqlari, majburan yopilganlar.
- Fiskal cheklar: yiqilgan va kutilayotganlar, sababi, qayta yuborish; provayder bo'yicha xatolar.
- Oflayn sinxron xatolari va ularni hal qilish.

### 3-to'lqin: "To'liq almashtirish" — batafsil

**P4-31 Qolgan bo'limlar**
- Mijozlar va yordam (4.6): mijoz kartasi, bloklash va sessiyalarni yopish, shikoyatlar qutisi va tayyor javoblar,
  shubhali holatlar.
- Marketing (4.7): bannerlar va aksiyalar, promo-kodlar va ularning statistikasi, kategoriyalar tartibi.
- Tizim (4.9): sozlamalar (maxfiy kalitlar to'liq ko'rsatilmaydi), viloyatlar va tumanlar, feature flag'lar.
- Ko'rsatkichlar: MRR, churn, arizadan faol ovqatxonagacha konversiya; har ro'yxatda Excel eksport.
- Integratsiyalar bo'limining joyi va ma'lumot modeli (5-bosqichga tayyorgarlik).

**P4-32 Moslik va sinov**
- 8-bo'lim jadvali bo'yicha eski panelning har imkoniyati yangi markazda borligini tekshirish.
- Haqiqiy server bilan e2e (staging), skrinshotlar galereyasi, mustaqil review va tuzatishlar.

**P4-33 O'tish**
- Jamoa uchun qo'llanma (`docs/guides/boshqaruv-markazi.md` to'liq).
- Egasi roziligi bilan ikkala eski Filament panelni o'chirish; Mini App'dagi superadmin ekranlari va eski
  `/superadmin/*` JSON endpointlari olib tashlanadi (12-bo'lim, 1-band qaroriga ko'ra, ertaroq ham). **Bajarildi**
  (8-bo'lim).

## 10. Tekshiruv

- Har bir admin API: har bir rol uchun ruxsat testlari, jurnalga yozilishi, pul amallarida idempotentlik va ikki
  kishilik tasdiq.
- Billing: oy oxiri va yillik hisob-fakturalar, chegirma qoidasi, tarif cheklovlari kassada, mavjud do'konlarni
  o'tkazish.
- Web: lint, typecheck, unit testlar, haqiqiy server bilan e2e, skrinshotlar galereyasi.
- Xavfsizlik: mustaqil review (2FA, sessiyalar, ruxsatlar, maxfiy kalitlar, shaxsiy ma'lumotlar).

## 11. Bu bosqichga kirmaydi (keyin)

- **5-bosqich: integratsiyalar** — boshqa POS'lar va agregatorlar bilan: [PHASE5_PLAN.md](PHASE5_PLAN.md).
- **6-bosqich: POS barcha formatlar uchun** (kafe, restoran, fast food, somsaxona, banket va boshqalar):
  [PHASE6_PLAN.md](PHASE6_PLAN.md).
- RIZQIM kuryerlari tarmog'i va dispetcherlik (RIZQIM kuryeri stavkasi shundan keyin to'liq ishlaydi): [ROADMAP.md](ROADMAP.md).
- Ombor va taom tannarxi.
- Didox orqali elektron hisob-faktura (egasi kerak desa, 2-to'lqinga qo'shiladi).
- Rus va ingliz tarjimasi.

## 12. Egasining qarorlari va hali kerak bo'lganlar

**Qabul qilingan:**
- 2FA — telefon ilovasi (Google Authenticator) (27.10.2026). Bajarildi.
- Jamoa rollari — 5-bo'limdagi oltita, har rol ruxsatini superadmin o'zgartiradi (27.10.2026). Bajarildi.
- Egasi nomidan kirish — **kerak emas** (28.10.2026).
- Obuna to'lovi — payoutdan avtomatik ushlab qolinadi (netting) (28.10.2026). 2-to'lqinda (P4-23).
- Superadmin Telegram / Mini App orqali kirmaydi (2FA'siz kirish yopiladi); Mini App'dagi superadmin ekranlari va
  eski `/superadmin/*` JSON endpointlari olib tashlanadi (28.10.2026). 2-to'lqinda (P4-25).
- To'lanmagan obuna: to'lov muddatidan keyin 1, 3 va 7-kun eslatma, 7 kundan keyin yangi sozlamalar va tarifda yo'q
  funksiyalar yopiladi; kassa hech qachon to'xtamaydi. Mini App buyurtmalarini to'xtatadigan qarz chegarasiga faqat
  komissiya qarzi kiradi, obuna qarzi kirmaydi (28.10.2026).
- Qo'lda tuzatishda ikkinchi xodim tasdig'i 1 000 000 so'mdan boshlab (28.10.2026).
- Didox — hozircha yo'q (28.10.2026).
- Ogohlantirishlar — guruh ochilguncha superadmin chatiga (28.10.2026).
- Tarif ichidagi qurilmalar: Start 1 kassa; Asosiy 1 kassa + 1 oshxona ekrani; Pro 2 kassa + 1 oshxona ekrani
  (28.10.2026).
- Hali ishlayotgan mijoz ovqatxona yo'q: eski tariflardan o'tkazish (`billing:migrate-plans`) va eski superadminlarni
  qayta taklif qilish kerak emas; birinchi deployda superadmin `rizqim:admin:create` bilan ochiladi (28.10.2026).
- Ikkala eski Filament panelni (`/superadmin` va `/admin`) 3-to'lqinda o'chirishga rozilik berildi (28.10.2026).

**Hali kerak:**
1. Ogohlantirishlar uchun Telegram guruhi ("RIZQIM navbatchi") ochilsa — uning ID'si (`TELEGRAM_OPS_CHAT_ID`).
2. Admin manzili (masalan `admin.rizqim.uz`) va server (O'zbekistondagi server tavsiya: soliq API va Marketpleys
   talabi).
3. Integratsiyalar bo'yicha muzokaralar: [PHASE5_PLAN.md](PHASE5_PLAN.md), "Egasidan kerak".
