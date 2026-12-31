# Rizqim dizayn tizimi (Mini App va hamkor veb-panel)

Bitta manba — **`packages/ts/ui`** (`@rizqim/ui`, P1-25): tokenlar `packages/ts/ui/src/styles.css` (`--rz-*` o'zgaruvchilar va
Tailwind `@theme`), umumiy komponentlar `packages/ts/ui/src/components/` (`Button`, `IconButton`, `StatusBadge`, `Card`,
`Section`, `EmptyState`, `InlineError`, `Skeleton`, `Field`, `Dialog`, `Spinner`), formatlash `packages/ts/ui/src/lib/format.ts`.
Paket tilni, routerni va Telegram'ni bilmaydi: matnlar va til prop sifatida beriladi. Mini App ularni `@rizqim/ui` dan oladi
va `customer/miniapp/src/components/ui/` da faqat Mini App'ga xos qismlar qoladi: `StatusBadge`, `InlineError`, `Dialog` (til
ombori bilan qoplagich), `PageHeader`, `ProductImage`, `BottomDock`, `MainButtonHost`, `DialogHost`. Formatlash:
`customer/miniapp/src/lib/format.ts` (tilni `languageStore` dan olib `@rizqim/ui` ga uzatadi). Telegram:
`customer/miniapp/src/lib/twa.ts`, `lib/dialogs.ts`, `hooks/useMainButton.ts`. Hamkor paneli (`partner/web`) shu paketni
to'g'ridan-to'g'ri ishlatadi. Ulash va ishlatish: `packages/ts/ui/README.md`.

Mavzu (light/dark) Mini App'da Telegram'dan olinadi: `lib/twa.ts` `<html data-theme>` ni `WebApp.colorScheme` bo'yicha qo'yadi va
`themeChanged` da yangilaydi. Telegram tashqarisida (va hamkor veb-panelda) tizim sozlamasi (`prefers-color-scheme`) ishlaydi. Telegram
ranglari faqat `page`, `surface`, `fg`, `fg-subtle` uchun ishlatiladi; `fg-muted`, brend va holat ranglari — Rizqim'niki. Telegram
ranglari tokenlarga `--rz-host-page`, `--rz-host-surface`, `--rz-host-fg`, `--rz-host-fg-subtle` ilgaklari orqali beriladi
(`customer/miniapp/src/index.css`); ilgak berilmasa (veb-panel) tokenning o'z qiymati ishlaydi.

## Palitra

| Token (Tailwind nomi) | Light | Dark | Qayerda |
|---|---|---|---|
| `page` | TG secondary_bg, `#F4F5F7` | TG secondary_bg, `#0E1621` | Sahifa foni (body) |
| `surface` | TG section_bg/bg, `#FFFFFF` | TG section_bg/bg, `#17212B` | Kartochka, nav, sheet |
| `surface-2` | `#F1F3F5` | `rgba(255,255,255,.06)` | Input, chip, ikkinchi tugma |
| `line` | `rgba(15,23,42,.08)` | `rgba(255,255,255,.08)` | Chegara, ajratgich |
| `fg` | TG text, `#0F172A` | TG text, `#F1F5F9` | Asosiy matn |
| `fg-muted` | `#5F6B7A` | `#9AA8B6` | Ikkinchi darajali matn (Telegram hint EMAS) |
| `fg-subtle` | TG hint, `#94A3B8` | TG hint, `#7D8B99` | Faqat placeholder / disabled |
| `brand` / `on-brand` | `#C2410C` / `#FFFFFF` | `#FB923C` / `#1C1917` | Asosiy tugma, faol tab, narx |
| `brand-soft` / `brand-soft-fg` | `#FFF1E6` / `#9A3412` | `rgba(251,146,60,.16)` / `#FDBA74` | Yumshoq brend fon |
| `accent` | `#F59E0B` | `#FBBF24` | Faqat bezak (yulduzcha, nuqta) — ostida matn yo'q |
| `success` / `on-success` / `success-soft` / `success-soft-fg` | `#15803D` / `#FFF` / `#E8F6EE` / `#166534` | `#4ADE80` / `#052E16` / `rgba(34,197,94,.16)` / `#86EFAC` | Yetkazildi, to'landi |
| `warning` / `on-warning` / `-soft` / `-soft-fg` | `#B45309` / `#FFF` / `#FEF3C7` / `#92400E` | `#FBBF24` / `#1C1917` / `rgba(251,191,36,.16)` / `#FCD34D` | Kutilmoqda, ogohlantirish |
| `danger` / `on-danger` / `-soft` / `-soft-fg` | `#DC2626` / `#FFF` / `#FDECEC` / `#991B1B` | `#F87171` / `#1C1917` / `rgba(239,68,68,.16)` / `#FCA5A5` | Bekor, xato, o'chirish |
| `info` / `on-info` / `-soft` / `-soft-fg` | `#2563EB` / `#FFF` / `#EAF1FE` / `#1E40AF` | `#60A5FA` / `#0B1220` / `rgba(96,165,250,.16)` / `#93C5FD` | Jarayonda |
| `scrim` | `rgba(15,23,42,.5)` | `rgba(0,0,0,.6)` | Modal orqa foni |

Dark rejimda to'q rangli (solid) fon ustidagi matn **qorong'i** (`on-*`), oq emas.

### Kontrast (WCAG, ≥ 4.5:1)

Matn: surface / page / eng yomon holat (Telegram Android/iOS palitralari va `surface-2` ham hisobga olingan).

| Matn tokeni | Light | Dark |
|---|---|---|
| `fg` | 17.85 / 16.37 / 15.58 | 14.87 / 16.59 / 10.58 |
| `fg-muted` | 5.43 / 4.97 / 4.73 | 6.71 / 7.49 / 4.77 |
| `brand` (matn sifatida) | 5.18 / 4.75 / 4.52 | 7.20 / 8.03 / 5.12 |
| `brand-soft-fg` | 7.31 / 6.70 / 6.38 | 9.66 / 10.78 / 6.87 |
| `success-soft-fg` | 7.13 / 6.54 / 6.22 | 11.60 / 12.94 / 8.25 |
| `warning-soft-fg` | 7.09 / 6.50 / 6.19 | 11.30 / 12.61 / 8.04 |
| `danger-soft-fg` | 8.31 / 7.62 / 7.25 | 8.58 / 9.58 / 6.10 |
| `info-soft-fg` | 8.72 / 8.00 / 7.61 | 9.04 / 10.08 / 6.43 |
| `fg-subtle` | 2.56 (faqat placeholder/disabled — matn uchun emas) | 4.67 |

Juftliklar (matn / fon):

| Juftlik | Light | Dark |
|---|---|---|
| `on-brand` / `brand` | 5.18 | 7.73 |
| `brand-soft-fg` / `brand-soft` | 6.60 | 7.33 |
| `on-success` / `success` | 5.02 | 8.55 |
| `success-soft-fg` / `success-soft` | 6.40 | 8.72 |
| `on-warning` / `warning` | 5.02 | 10.48 |
| `warning-soft-fg` / `warning-soft` | 6.37 | 7.98 |
| `on-danger` / `danger` | 4.83 | 6.32 |
| `danger-soft-fg` / `danger-soft` | 7.28 | 7.32 |
| `on-info` / `info` | 5.17 | 7.36 |
| `info-soft-fg` / `info-soft` | 7.69 | 6.84 |
| `fg-muted` / `surface-2` (neytral badge) | 4.88 | 5.67 |

Dark soft fonlar Telegram'ning `#212D3B`, `#000`, `#1C1C1D` foni ustida ham ≥ 5.87.

**Qoida:** rangli matn uchun `text-*-soft-fg` ishlating. `success`/`warning`/`danger`/`info` solid ranglari matn
sifatida kulrang sahifada 4.21–4.6 ga tushadi — ular faqat fon (`on-*` bilan), ikonka va chegara uchun.

## Tipografika

| Klass | O'lcham / qator | Qachon |
|---|---|---|
| `text-caption` | 12 / 16 | Badge, nav yorlig'i, izoh. **Eng kichik o'lcham** |
| `text-footnote` | 13 / 18 | Ikkinchi darajali matn, bo'lim sarlavhasi |
| `text-body` | 15 / 20 | Asosiy matn, tugmalar (xodim ekranlarida tugma ≥ 14px) |
| `text-headline` | 17 / 22 | Kichik sarlavha, katta tugma |
| `text-title` | 20 / 26 | Ekran sarlavhasi |
| `text-display` | 28 / 34 | Katta raqamlar (jami summa) |

Og'irlik: `font-medium` (500) va `font-bold` (700). `font-extrabold` (800) faqat jami summalar uchun. `font-black`
ishlatilmaydi. KATTA HARFLI + keng harf oralig'i sarlavhalar yo'q.

Hamkor paneli, 1024px va undan keng ekran: kompyuterga uzoqroqdan qaraladi, shuning uchun kichik o'lchamlar bir pog'ona katta: `caption`
13 / 18, `footnote` 14 / 20, `body` 16 / 22, `headline` 18 / 24 (`partner/web/src/app/globals.css`). Mini App va admin saytda jadval o'zgarmaydi.

## Radius

`rounded-control` 10px (input, chip) · `rounded-card` 16px (kartochka, tugma) · `rounded-sheet` 24px (sheet, dialog).

## Komponentlar (`packages/ts/ui` va Mini App `components/ui`)

| Komponent | Qachon |
|---|---|
| `Button` | Har qanday tugma. `variant`: `primary` (ekran/kartochkaning bitta asosiy amali), `secondary` (boshqa amallar), `ghost` (past urg'u), `danger` (o'chirish, rad etish), `success` (ijobiy holat o'zgarishi). `size`: `md` 44px, `lg` 52px. `loading`, `icon`, `fullWidth`. O'chiq (`disabled`) tugma: `surface-2` fon, `fg-muted` matn, sabab o'qiladi; `loading` paytida rangi qoladi. Link uchun: `buttonClasses()` |
| `IconButton` | Faqat ikonka. `label` majburiy (aria-label). Hit area 44×44 |
| `StatusBadge` | Buyurtma holati. `audience="staff"` — xodim so'zlari ("Yangi") |
| `InlineError` | Ma'lumot yuklanmadi: sahifa ichida, nav ishlab turadi, "Qayta urinish" (`onRetry={refetch}`) |
| `EmptyState` | Ro'yxat bo'sh: ikonka, sarlavha, matn, bitta keyingi amal |
| `Card`, `Section` | Kontent bloki (surface, 16px, `line` chegara); sarlavhali guruh |
| `PageHeader` | Ekran sarlavhasi; `back` — Telegram ichida chizilmaydi (Telegram BackButton ishlaydi) |
| `Dialog` | Yagona modal: `variant="sheet"` (forma, tanlov) yoki `"center"` (savol). Escape, fokus, scroll lock |
| `Spinner` | Tugma/hudud ichidagi yuklanish |
| `Skeleton`, `CardSkeletons` | Ro'yxat/kartochka yuklanayotganda o'rnidagi kulrang bloklar |
| `Field`, `fieldClass` | Yorliqli forma maydoni; har bir input/select/textarea ko'rinishi (17px, 44px) |
| `ProductImage` | Taom rasmi yoki neytral o'rinbosar (rasm yo'q, generatsiya qilingan avatar, yuklanmagan rasm) |
| `useMainButton` | Ekranning bitta asosiy amali ("Buyurtma berish", "Saqlash"): sahifaning o'z tugmasi, pastki dock'da, bo'limlar ustida. Xodim ekranlari `hostButton: true` beradi: Telegram ichida ularda Telegram'ning o'z MainButton'i chiqadi. Mijoz ekranida u hech qachon chiqmaydi (u bo'limlardan ham pastda turadi, harfi va rangi bizniki emas). Stek: oxirgi ochilgan egasi (masalan, sahifa ustidagi sheet) ko'rsatiladi, u yopilsa yoki `visible: false` bo'lsa oldingisi qaytadi. `onClick` Promise qaytarsa, tugaguncha qayta bosish e'tiborsiz. `settle` — pul sarflaydigan yoki qaytarib bo'lmaydigan amal: tugma oxirgi marta bosilgandan yoki boshqa amaldan (aylanib turgan bo'lsa ham) almashgandan keyin 700 ms bosilmaydi, e'tiborsiz qolgan bosish bu vaqtni qayta boshlamaydi. `target` — amal nimaga tegishli: so'zi bir xil, lekin boshqa buyurtma ham boshqa amal. `needsNetwork: false` — serversiz ishlaydi, internet yo'q paytda ham bosiladi |
| `showAlert` / `showConfirm` / `showPopup` | `lib/dialogs.ts`: Telegram popup yoki ilova ichidagi dialog. Promise qaytaradi |
| `selectionChanged()`, `notificationOccurred()` | `lib/twa.ts`: tab/nav/stepper uchun; amal natijasi uchun |

`ErrorFallback` — faqat kirish (auth) xatosi uchun. Sahifa ichida `FullScreenLoader` emas, skeleton yoki
`RouteFallback`.

Pastki dock (`components/ui/BottomDock.tsx`): asosiy tugma → savat paneli → nav. Balandligi
`--rz-dock-height` ga yoziladi; sahifa `pb-dock` bilan, pastki suzuvchi elementlar `bottom-dock` bilan joylanadi.
Safe area (`env(safe-area-inset-bottom)`, `--tg-safe-area-inset-bottom`, `--tg-content-safe-area-inset-bottom`)
hisobga olinadi. Sahifalarda `fixed bottom-[NNpx]` yozmang.

**Ikki marta bosish.** Mijoz ekranining pastida turgan hamma narsa (dock va `ActionBar`) uchun bitta qoida, bitta joyda:
`hooks/pressGuard.ts`. Oxirgi 700 ms ichida shu joyning o'zi (48px dan yaqin) bosilgan bo'lsa va barmoq ostidagi tugma o'shandan beri paydo bo'lgan,
siljigan yoki boshqa ishga o'tgan bo'lsa, bosish olinmaydi. O'zgarmagan narsa (bo'limlar) istalgancha tez bosiladi; klaviatura va ekran
o'quvchisi har doim ishlaydi. Yangi tugmaga alohida belgi kerak emas: u dock yoki `ActionBar` ichida tursa, bas.

## Mijoz ilovasining ko'rinishi

Mijoz ko'radigan ekranlar (Mini App'da mijoz roli, kirishdan oldingi ekran, o'rnatiladigan ilova) o'z ko'rinishiga ega.
Xodim ekranlari, hamkor paneli va admin sayt yuqoridagi umumiy ko'rinishda qoladi; `packages/ts/ui` o'zgarmaydi.

`src/lib/look.ts` rolga qarab `<html data-look="shop">` yoki `"staff"` qo'yadi. `shop` da `src/index.css` paket tokenlarini
qayta bog'laydi (sahifa = `surface`, `brand` = `ink`, `surface-2`, `brand-soft` va `info-soft` = `soft`: mijoz ekranida ko'k rang yo'q), shuning uchun paketning
`Button`, `Dialog`, `Field` kabi qismlari ham shu ko'rinishda chiqadi. Telegram bergan ranglar (`--rz-host-*`) avvalgidek ishlaydi.
Qorong'i temada mijoz ekranining kulranglari tussiz (`fg-muted` `#aeaeb2`): Telegram'ning iPhone'dagi foni `#2c2c2e` oddiy kulrang,
paketning ko'kimtir kulranglari unda ajralib qoladi. Yangi rang uchala fonda (`#17212b`, `#2c2c2e`, `#1c1c1e`) 4.5 dan past bo'lmasin (`src/test/darkShop.test.ts`).

**Shrift.** "Rizqim Sans": lotin uchun Plus Jakarta Sans, kirill uchun Manrope (ikkalasi OFL, `src/fonts/`), qalinligi 500–800.
Fayllar ilova ichida, tarmoqdan olinmaydi. U kelguncha telefonning kengligi tenglashtirilgan o'z shrifti turadi.

| Token | Light | Dark | Qayerda |
|---|---|---|---|
| `action` / `on-action` | `#f4590b` / `#ffffff` | shu | ekrandagi bitta asosiy tugma, dumaloq "+", belgilangan radio va katak, buyurtmaning hozirgi qadami, ochiq bo'lim (ikonka va yozuv; qorong'i temada `tab-on`), sevimlining yuragi. Boshqa hech qayerda |
| `tab-on` | `action` | `#ff6a1f` | faqat ochiq bo'limning ikonkasi va yozuvi: 13px yozuv `#2c2c2e` da ham 4.5 dan past bo'lmasin |
| `ink` / `on-ink` | `#0f172a` / `#ffffff` | `#f5f5f7` / `#101012` | kichik va ikkinchi asosiy tugma, savatdagi son |
| `soft` | `#f4f5f7` (xodim ochgan do'kon sahifasida `ink`, 4,5%: u yerda sahifaning o'zi `#f4f5f7`) | oq, 8% | sokin tugma, maydon, oddiy eslatma, bo'limlar orasidagi 8px tasma |
| `sun` / `on-sun` | `#ffe3a6` / `#0f172a` | `#4a3a16` / `#ffe3a6` | aksiya, kirish ekranining tepasi, "taom tugadi" va "eng kam summa" eslatmalari, to'lov kutilayotgan holat |
| `plate`, `plate-kebab`, `plate-burger`, `plate-pizza`, `plate-cake` | `#f8e3c0`, `#f1ddc6`, `#ffe3a6`, `#f9dccb`, `#f8dde2` | sokin to'q | turkum rasmi turgan joy |
| `night` / `on-night` / `night-muted` | `#0f172a` / `#ffffff` / `#cbd5e1` | `#101012` / shu / `#c7c7cc` | qora kartochka: keshbek, do'stni taklif qilish, "Ertaga 09:00 da ochiladi" |
| `night-line` | yo'q | oq, 10% | qora kartochkaning ingichka cheti: qorong'i sahifada uni fondan ajratadi |
| `outline` / `track` | `#cbd2da` / `#dfe3e8` | oq, 24% / 16% | tanlanmagan tanlov chizig'i / qadamlar chizig'i |

O'lchamlar: matn `note` 14/20, `item` 16/22, `main` 19/24, `heading` 21/27, `screen` 25/30, `hero` 28/35; radius `field` 16,
`button` 18, `tile` 20, `photo` 22, `panel` 28. Sahifa cheti 20px (`px-5`).

### Kontrast

| Juftlik | Light | Dark |
|---|---|---|
| `on-action` / `action` | **3.34** | **3.34** |
| `tab-on` / sahifa (`#17212b`; Telegram'da `#2c2c2e`) | **3.34** | 5.69; 4.87 |
| `on-ink` / `ink` | 17.85 | 17.46 |
| `fg` / `soft` | 16.37 | 11.75 |
| `fg-muted` / sahifa (`#17212b`; Telegram'da `#2c2c2e`) | 5.43 | 7.37; 6.3 |
| `fg-muted` / `soft` | 4.97 | 5.8; 4.9 |
| `on-sun` / `sun` | 14.27 | 8.8 |
| `night-muted` / `night` | 12.02 | 11.29 |

**Egasining qarori (31.12.2026):** `#f4590b` ustidagi oq yozuv (3.34:1) 4.5:1 dan past, lekin ikki joyda ruxsat etilgan: 19px/800 va
undan katta tugma yozuvi hamda yorug' temada ochiq bo'limning 13px yozuvi (u ikonka va qalinlik bilan ham ajraladi). Kichikroq oq yozuv kerak
bo'lsa, tugma `ink` bo'ladi.
`sun` ustida `fg-muted` yozilmaydi (4.34).

### Qismlar (`src/components/look`)

- `ShopButton` (`kind`: `main` 56px, `ink`, `soft`, `link`; `amount` — o'ngdagi summa), havola uchun `shopButtonClasses()`; `RoundButton` — 44px ikonka.
- Sahifaning asosiy tugmasi: `useMainButton({ text, amount, onClick })`. Uni pastki dock chizadi va klaviatura ustida tutadi. Dock yo'q
  ekranda yoki tugma yonida yana biror narsa kerak bo'lsa: `<ActionBar>`. O'zi joy qoldiradi, klaviatura ochilsa uning ustida turadi. Uning foni ham, dokning foni ham (ichida biror narsa bo'lsa) ekran chetigacha tushadi: tugma ostidan sahifa yozuvi ko'rinib qolmaydi; bo'sh dok esa hech narsani yopmaydi.
- `Segmented`, `Chip`, `ChoiceTile`, `ChoiceRow` — tanlovlar; `QuantityStepper` (`size`: `line`, `bar`, `weight`); `ListRow`; `SelectRow` — telefonning o'z ro'yxatidan tanlanadigan qator (filial, vaqt);
  `TextField`, `softFieldClass`. `Segmented` da `note` — bo'lak nega o'chiqligi, `reselect` — olinganini yana bosish ham aytiladi.
- Bo'lim sahifasi ustida ochiladigan ekran (savatdagi to'lov, manzil, qabul qilingan buyurtma): `useSubPageOpen('step' | 'end')`
  (`lib/subPage.ts`). Pastki bo'limlar yashirinadi; `step` da Telegram'ning orqaga tugmasi chiqadi, `end` da ekranning o'z tugmalari bor.
- `NightCard`, `SunNotice`, `SoftNotice`, `NightNotice`; `BAND` — bo'limlar orasidagi tasma; `PageHeader` da `large` — bo'limning o'z sahifasi.
- `ShopSection` — sarlavhasi (va o'ngda havolasi) bor bo'lim.
- Katalog (`components/catalog`): `CategoryTile`; `StoreCard` (`cover` — katta rasm, `row` — qator) va `StoreRow`; `DishRow` — taom qatori;
  `ProductCard` — ikki ustunli taom; `AddButton` — rasm ustidagi "+" yoki savatdagi son; `PickRow` — radio/katakli qator; `Rating`, `Stars`.
- `DishPage` — taomning butun ekranli oynasi (`ProductSheet` shuni ishlatadi): Escape, tizimning "orqaga"si, tugma va pastga surish yopadi.
- Savat paneli (`FloatingCartBar`) faqat restoran menyusida, pastki menyu o'rnida turadi. Boshqa ekranlarda savatga pastki menyudan kiriladi.
- Server yubormagan narsa (vaqt, baho, yetkazish narxi) yozilmaydi va o'rniga taxmin qo'yilmaydi.
- Pastki menyu: `components/navigation` (`shopIcons.tsx`). Buyurtmalardagi nuqta ilova o'qib bo'lgan ro'yxatdan chiqadi, alohida so'rov yo'q.
- Rasmlar: `src/pictures/index.ts` — turkum va bo'sh holatlar uchun yagona joy. Rasmi yo'q nom ikonkasi bilan qoladi. Server bergan rasm har doim birinchi.

**Klaviatura.** Maydoni bor har bir ekranda klaviatura ochiq paytda maydon, asosiy tugma va chiqish yo'li ko'rinib turadi; pastki menyu
va rozilik satri yashirinadi, katta rasm kichrayadi. `--rz-keyboard` — klaviatura sahifani qancha yopgani:
sahifa klaviatura uchun kichraygan bo'lsa 0, aks holda balandligi. Telegram ikkalasini ham qilishi mumkin; balandlik `visualViewport`
va Telegram'ning `viewportChanged` xabaridan (qaysi biri kichik bo'lsa) olinadi, ikki marta sanalmaydi. Klaviatura ochiqligida
`<html data-keyboard>` turadi va pastki safe area 0 bo'ladi: uni klaviatura yopgan.
Telegram oynasi yarim ochilgan bo'lsa, sahifaning oxiri ekrandan pastda qoladi: `--rz-keyboard` ga shu ham qo'shiladi, dock va varaqlar ko'rinib
turgan joyning oxirida turadi. Oyna sudralayotganda qiymat o'zgarmaydi. Klaviatura ustida 220px dan kam joy qolsa (yonboshlatilgan
telefon) `<html data-low>` turadi: dock va `ActionBar` qotib turmaydi, sahifa oxiriga o'tadi, joy maydonga qoladi (`low:` varianti).
Brauzer testida Telegram'ning o'z tugmasi, klaviaturasi va ranglari: `e2e/telegramHost.ts`.
Bitta tekshiruv ikkala ilova uchun: `e2e/keyboardFlow.ts` (`aboveKeyboard`).

**Pastki menyusiz sahifa.** `useFullScreenPage()` — sahifa ochiq turganda menyu yo'q (to'lov kutilmoqda, baholash, ma'lumotlar, manzil, raqam,
hisobni o'chirish). Ishini tugatgan sahifadan `useLeave(ota sahifa)` bilan chiqiladi. Profil sahifalari: `/profile/{info,addresses,invite,settings,phone,delete}`,
buyurtma: `/orders/<uuid>` va `/orders/<uuid>/rate`.

## Holat ranglari (`packages/ts/ui/src/lib/orderStatus.ts`; Mini App'da `lib/orderStatus.ts` unga yorliq kalitlarini qo'shadi)

| Guruh | Holatlar | Badge |
|---|---|---|
| warning | `new` | `bg-warning-soft text-warning-soft-fg`, soat |
| info | `accepted` (✓), `preparing` (oshpaz), `ready` (quti), `courier_assigned` (odam), `on_the_way`/`delivery` (velosiped) | `bg-info-soft text-info-soft-fg` |
| success | `delivered` | `bg-success-soft text-success-soft-fg` |
| danger | `canceled` (×), `rejected` (taqiq) | `bg-danger-soft text-danger-soft-fg` |
| neutral | `refunded`, noma'lum holat | `bg-surface-2 text-fg-muted` |

Bir guruhdagi holatlar ikonka va yorliq bilan farqlanadi, rang bilan emas. Badge pulslamaydi.

## Formatlash (`lib/format.ts`)

- Pul: `formatMoney(v)` → uz `25 000 so'm`, ru `25 000 сум`, en `25,000 UZS`. Butun so'm, bo'shliqlar ajralmas (NBSP).
- Son: `formatNumber(v)` (ball, dona).
- Sana/vaqt: `formatDate` → `19-okt` (boshqa yil: `19-okt 2025`), `formatTime` → `20:12` (24 soat),
  `formatDateTime` → `19-okt, 20:12`. O'zbek oy nomlari kodda (Chromium `Intl` "M10" chiqaradi); ru/en — `Intl`.
- Buyurtma raqami: `formatOrderCode(order)` → `#E101` (short_code; yo'q bo'lsa uuid boshi).
- To'lov usuli: `getPaymentMethodLabel(method, t)` (`lib/paymentMethod.ts`) — "CASH" emas, "Naqd pul".

## Qilmang

- Xom ranglar: `slate-*`, `amber-*`, `gray-*`, `bg-white`, `text-white`, `text-black`, `bg-[#...]`. Faqat tokenlar.
- Eski aliaslar: `bg-bg`, `bg-secondary`, `text-hint`, `text-text`, `*-primary` (vaqtincha ishlaydi, yangi kodda yo'q).
- Telegram `hint` rangini matn uchun ishlatmang (kontrasti 2.1–2.9) — `text-fg-muted`.
- 12px dan kichik matn (`text-[10px]`, `text-[9px]` ...).
- `alert()` / `confirm()` — `showAlert` / `showConfirm`.
- Ma'lumot xatosida butun ekranli xato — `InlineError`.
- `toLocaleString()`, `Intl.NumberFormat`, `' UZS'` qo'lda — `formatMoney` / `formatDateTime`.
- Rangni yagona belgi qilish (holat faqat rang bilan) va `animate-pulse` badge'larda.
- 44px dan kichik bosiladigan element.

## Nazorat

`customer/miniapp/src/test/designSystem.test.ts` har bir `.tsx` faylni (shu jumladan `packages/ts/ui/src` dagilarni) tekshiradi (xom ranglar, eski aliaslar, < 12px matn,
`alert/confirm`). Hali o'tkazilmagan fayllar `src/test/designSystemAllowlist.ts` da. Faylni o'tkazgach uni ro'yxatdan
o'chiring; ro'yxatdagi toza fayl testni yiqitadi (ro'yxat faqat qisqaradi). Asosli istisno: qator oxirida
`design-ok: <sabab>` izohi.
