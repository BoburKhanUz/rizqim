/*
 * rizqim.uz: bitta sozlama fayli. Har bir qiymat EGASI BERADI (placeholder) va shu yerda almashtiriladi,
 * HTML va matn fayllariga tegish shart emas. Fayl deploy bilan o'zgaradi (nginx uni no-cache beradi).
 *
 * Konfiguratsiya kalitlari:
 *   siteUrl, botUrl, businessUrl, phone, phoneHref, telegramHandle, telegramUrl, address (uz/ru),
 *   legal.name, legal.stir, legal.address (uz/ru), legal.email (maxfiylik va shartlar sahifalaridagi rekvizitlar),
 *   social.telegram, social.instagram (bo'sh = ko'rinmaydi), faq.<id> (javob; null = matn fayllaridagi javob),
 *   visits (true = sahifa ko'rishlari sanog'i va arizaga utm_*; hozircha false),
 *   tariffs.* (null = "Tariflar" bloki umuman ko'rinmaydi), photos.<nom> (true = img/photos/<nom>.webp va <nom>-1x.webp ishlatiladi).
 * Hech qachon o'ylab topilgan narx yozmang: faqat egasi bergan haqiqiy qiymat.
 */
window.RZ_SITE = {
  // EGASI BERADI: asosiy sayt manzili (sitemap.xml, canonical, og:url shu bilan mos bo'lsin)
  siteUrl: 'https://rizqim.uz',

  // EGASI BERADI: Telegram bot havolasi (asosiy tugma "Telegram'da ochish"). Hozir .env.example dagi VITE_BOT_USERNAME
  botUrl: 'https://t.me/rizqimbot',

  // Hamkor paneli (tayyor: business.rizqim.uz)
  businessUrl: 'https://business.rizqim.uz',

  // EGASI BERADI: aloqa. Bo'sh ('') = joy ko'rinmaydi (soxta raqam yoki havola hech qachon chiqmaydi)
  phone: '',
  phoneHref: '',
  telegramHandle: '',
  telegramUrl: '',
  address: { uz: '', ru: '' },

  // EGASI BERADI: kompaniya rekvizitlari. /maxfiylik va /shartlar sahifalarining oxirgi bo'limida ko'rsatiladi
  // (telefon va Telegram yuqoridagi phone, phoneHref, telegramHandle, telegramUrl dan olinadi).
  // Bo'sh ('') = sahifada "[egasi kiritadi]" ko'rinadi. Hech qachon o'ylab topilgan qiymat yozmang.
  legal: {
    name: '',                 // yuridik nomi, masalan: "... MChJ" (guvohnomadagidek)
    stir: '',                 // STIR (9 raqam)
    address: { uz: '', ru: '' }, // yuridik manzil
    email: '',                // shaxsga doir ma'lumotlar va murojaatlar uchun e-pochta (mailto havolasi o'zi yasaladi)
  },

  // EGASI BERADI: faqat haqiqatan bor ijtimoiy tarmoqlar. Bo'sh qator ('') = tugma ko'rinmaydi
  social: {
    telegram: '',
    instagram: '',
  },

  // Savollarga javoblar: asosiy matn i18n/*.js da (faq.a.<kalit>), koddan va qo'llanmalardan tekshirilgan. Bu yerda qiymat
  // berilsa, o'shaning o'rniga oddiy matn sifatida shu chiqadi. Narx savollari (price, commission, free) prices dan olinadi.
  // Misol: time: { uz: "...", ru: "..." }
  faq: {
    price:      { uz: null, ru: null },
    commission: { uz: null, ru: null },
    free:       { uz: null, ru: null },
    pos:        { uz: null, ru: null },
    payments:   { uz: null, ru: null },
    devices:    { uz: null, ru: null },
    offline:    { uz: null, ru: null },
    fiscal:     { uz: null, ru: null },
    time:       { uz: null, ru: null },
    data:       { uz: null, ru: null },
    lang:       { uz: null, ru: null },
  },

  // Narxlar (egasi 30.12.2026 da ochiq yozishga rozi bo'ldi). Manba: backend/config/billing.php (tests/check.mjs solishtiradi).
  // Narx boshqaruv markazida o'zgarsa, shu yerda ham o'zgartiring va `node infra/landing/tests/check.mjs --sync` ishga tushiring:
  // matnlardagi {plans.start.month} kabi joylar va jadval kataklari shu qiymatlardan to'ladi.
  // prices: null bo'lsa narx bloki, narx savollari va narx yozilgan yorliqlar ko'rinmaydi.
  prices: {
    commission: 10,          // Telegram buyurtmasidan, foiz: Rizqim kuryeri, o'z kuryeri va olib ketish uchun bir xil; kassadagi savdo 0
    trialDays: 14,
    plans: {                 // so'm; pos, kds: tarifga kirgan kassa va oshxona ekranlari soni
      start:  { month: 149000, year: 1490000, pos: 1, kds: 0 },
      asosiy: { month: 249000, year: 2490000, pos: 1, kds: 1 },
      pro:    { month: 449000, year: 4490000, pos: 2, kds: 1 },
    },
    extraPos: 59000,         // qo'shimcha kassa, oyiga
    extraKds: 29000,         // qo'shimcha oshxona ekrani, oyiga
    yearlyMonths: 10,        // yillik to'lov necha oy narxida
    bonusOver: 1000000,      // bir oylik komissiya shundan oshsa,
    bonusPercent: 50,        // keyingi oy asosiy narxga chegirma
  },

  // EGASI BERADI: rasmlar. site/img/photos/<nom>.webp (2x) va <nom>-1x.webp fayllari (o'lchamlari: img/photos/README.md).
  // true = rasm ishlatiladi, false = hozirgi SVG chizma. Fayl topilmasa ham chizma qaytadi. 
  // Ilovalarning haqiqiy ekranlari alohida: img/screens (sozlamasiz, img/photos/README.md oxirida).
  photos: {
    'hero-food': true,
    'storefront': true,
    'pos-devices': true,
    'scooter': true,
  },

  // EGASI BERADI: sahifa ko'rishlari sanog'i. true = har sahifa ochilganda bitta POST /api/v1/landing/visits (sahifa, utm_*,
  // kelgan sayt domeni, til; cookie va saqlash yo'q) va ariza formasi utm_* ni ham yuboradi. Maxfiylik siyosati yangilanib,
  // serverda ANALYTICS_ENABLED (yoki ANALYTICS_LANDING_ENABLED) yoqilgandan keyingina true qiling; server o'chiq bo'lsa ham 204 qaytaradi.
  visits: false,

  // Forma uchun API (bir xil origin; nginx faqat POST /api/v1/store-applications va GET /api/v1/locations ni o'tkazadi)
  apiBase: '/api/v1',
};
