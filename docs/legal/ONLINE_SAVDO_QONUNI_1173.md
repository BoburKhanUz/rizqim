# Elektron tijorat qonuni (O'RQ-1173) va RIZQIM

> **Qonun:** O'RQ-1173, 10.09.2026. Rasmiy e'lon: 11.09.2026 (QMMB 03/26/1173/0918). **Kuchga kirishi: 12.12.2026.**
>
> **Bu hujjat nima:** qonun matni va bugungi kodni solishtirish (12.12.2026). Huquqiy xulosa emas: belgilangan savollarni yurist tasdiqlashi kerak.

## Bizga taalluqlimi

**Ha.** Qonun quyidagi turlarni ajratadi:
- "elektron savdo platformasi" — tovar, ish va xizmatlar oldi-sotdisi uchun shartnoma tuzish va to'lov qilish tizimi;
- "buyurtmalar agregatori" — xizmat va ishlar uchun shunday tizim.

RIZQIM marketplace (Mini App, onlayn to'lov platformaga tushadi, keyin do'konga o'tkaziladi) ulardan biriga kiradi. Ikkalasining majburiyatlari deyarli bir xil (13 va 13¹-moddalar). Farqi bitta: agregator xizmatning yakuniy narxini o'zi belgilashga haqli.

**Bizga taalluqli emas:**
- 1-modda: chet el kompaniyalarining soliqlari;
- 13²-modda: raqamli striming;
- 27¹-modda: raqamli mahsulot eksporti.

Kassa (POS) qismiga qonun bevosita tegmaydi.

## Talablar va bizdagi holat

| # | Talab (modda) | Bizda bugun | Nima qilish kerak |
|---|---|---|---|
| 1 | Elektron tijoratdagi hisob-kitoblar **faqat alohida bank hisobvarag'i** orqali. Operator, yuridik shaxs va YaTT sotuvchilarga taalluqli; YaTT va o'zini o'zi band qilganlar elektron hamyondan ham foydalanishi mumkin (23-m.) | Do'konga pul **16 xonali karta raqamiga** qo'lda o'tkaziladi (`POST /owner/payouts`, `payout_requests.card_number`). Do'konning `bank_account` maydoni bor, lekin ishlatilmaydi | Pul do'konning elektron tijorat uchun ochilgan hisobvarag'iga o'tkazilsin: hisob raqam, MFO, STIR, egasi do'kon yuridik shaxsi bilan bir xil. Karta faqat YaTT uchun, yurist tasdiqlasa. **RIZQIM'ning o'zi ham alohida hisobvaraq ochadi** (egasi) |
| 2 | Platforma **foydalanish qoidalari, ommaviy oferta** va qonun bo'yicha majburiy boshqa ma'lumotni joylashi shart (13-m.) | **Yo'q.** Oferta, foydalanish shartlari, maxfiylik siyosati yo'q; foydalanuvchi rozilik bergani yozilmaydi | Mijoz va do'kon uchun alohida hujjatlar (matnini yurist yozadi). Mini App va panelda ko'rsatish, versiyasi va rozilik qayd etiladi |
| 3 | Qoidalar o'zgarsa yoki platforma to'xtasa, **kamida 30 kun oldin** platformada e'lon (13-m., 13¹-m.) | Do'konlarga Telegram xabar yuborish bor. **Mijozlarga yo'q** | Hujjatning yangi versiyasi kuchga kirish sanasi bilan; Mini App'da e'lon; mijozlarga Telegram xabar |
| 4 | Sotuvchi o'zi haqidagi ma'lumot bilan birga **qaytarish va pulni qaytarib berish tartibi va shartlarini** ko'rsatadi (16-m., yangi 8-xatboshi) | Do'kon sahifasida yuridik nomi, STIR va qaytarish shartlari **ko'rsatilmaydi** (bu maydonlar ataylab yashirilgan) | Do'kon sahifasida "Sotuvchi haqida": yuridik nomi, STIR, manzil, telefon, qaytarish shartlari (namuna matn + do'kon o'zgartira oladi) |
| 5 | Xaridorga **sharh qoldirish** imkoni; sharhni **o'zgartirmaslik va saqlash** (13-m.) | Do'kon bahosi va izohi bor; do'kon ham, admin ham o'zgartira olmaydi (yaxshi). Lekin mijoz yoki do'kon o'chirilsa, sharh ham **butunlay o'chadi** | Sharhlar o'chirilmasin: mijoz o'chsa, ismi yashiriladi, sharh qoladi. Qonun talab qilgan holatda yashirish faqat admin orqali, sababi qayd etiladi |
| 6 | Tovar va xizmatlarni **taklif qilish va tartiblash algoritmi shaffof** bo'lishi (13-m.) | Do'konlar faqat masofa bo'yicha tartiblanadi, pullik ko'tarish yo'q. Lekin bu hech qayerda yozilmagan | Mini App'da "Do'konlar qanday tartiblanadi" degan qisqa sahifa |
| 7 | Litsenziya yoki ruxsat talab qilinadigan faoliyatda sotuvchining **litsenziyasi va ruxsatnomasini tekshirish** (13-m.) | Do'kon arizasida STIR bor; litsenziya maydoni va hujjat yuklash yo'q | Arizada hujjat yuklash. Spirtli ichimlik va tamaki: marketplace'da taqiqlansin yoki litsenziya talab qilinsin (egasi qarori) |
| 8 | Taqiqlangan va cheklangan tovarlarni sotishga **barham berish** (13-m.) | Spirtli ichimlik va tamaki uchun hech qanday belgi yo'q | Mahsulotga "cheklangan" belgisi; bunday mahsulot marketplace'da ko'rinmaydi |
| 9 | Sifatsiz ovqat bo'yicha **asosiy javobgar sotuvchi**. Sotuvchi talabni bajara olmasa, **platforma xaridor oldida subsidiar javobgar** (12-m.) | Shikoyatlar va admin orqali pul qaytarish bor (ikki admin tasdiqlaydi). Click/Payme pulini qaytarish provayder kabinetida qo'lda qilinadi | Do'kon bilan shartnomada javobgarlik va platformaning qaytarish huquqi yoziladi (yurist). Kod tomoni asosan bor |
| 10 | Operator **"eskrou"** xizmati ko'rsatsa va sotuvchi pulni qaytarishdan bosh tortsa, operator shartnoma asosida pulni xaridorga **o'zi qaytarishi mumkin** (27-m.) | Platforma kassasiga tushgan pul do'konga faqat yetkazilgandan keyin o'tadi; admin qaytarishni do'kon roziligisiz qila oladi. Do'kon o'z Click/Payme hisobiga pul olsa, platforma bu pulni ushlab turmaydi | Shartnomaga band qo'shiladi. Keyinroq: Click/Payme orqali avtomatik qaytarish |
| 11 | Shaxsga doir ma'lumotlar maxfiyligi; to'lovlarda axborot va kiberxavfsizlik (13-m.) | Do'konlar orasidagi himoya (M4), audit jurnali, karta raqami javoblarda qaytmaydi | Server joylashuvi bo'yicha yurist xulosasi (avval ham ochiq edi). Maxfiylik siyosati (2-band) |
| 12 | Murojaatlarni qonunda belgilangan tartibda ko'rib chiqish; vakolatli organga ma'lumot berish (13-m.) | Shikoyat, javob va moderatorga yuborish bor | Javob berish muddatlari va ma'lumot berish tartibini yurist aniqlaydi |

## Yurist uchun savollar

1. RIZQIM qonun bo'yicha "elektron savdo platformasi operatori"mi yoki "buyurtmalar agregatori operatori"mi?
2. Yetkazishda yoki olib ketishda naqd to'lov 23-moddaga ko'ra hali ham mumkinmi? Bizda naqdni do'kon yoki uning kuryeri oladi.
3. YaTT do'kon pulni kartaga olishi mumkinmi, yoki bu ham alohida hisobvaraq yoki elektron hamyon bo'lishi kerakmi?
4. Do'kon o'z Click/Payme hisobiga pul olsa (platformadan o'tmasa), u ham alohida hisobvaraqqa tushishi shartmi? Buni biz tekshirishimiz kerakmi?
5. Platformaning subsidiar javobgarligi uchun shartnomada qanday cheklov qo'yish mumkin ("shartnomada boshqacha nazarda tutilmagan bo'lsa")?
6. Ovqatlanish do'konlari uchun qaysi litsenziya yoki ruxsatnomani tekshirishimiz shart (umumiy ovqatlanish xabarnomasi, spirtli ichimlik litsenziyasi)?
7. Murojaatlarga javob berish muddati qancha?
8. Mijozlarning shaxsiy ma'lumoti saqlanadigan server O'zbekistonda bo'lishi shartmi?

## Bajarilganlar

- **Q1 (19.12.2026):** 4, 5 va 6-bandlar.
  - 4-band: do'kon sahifasida "Sotuvchi haqida" va qaytarish shartlari. Bu shartlarni do'kon egasi panelda yozadi, yozmasa platformaning namuna matni ko'rsatiladi (uni yurist tekshirishi kerak).
  - 5-band: sharhlar o'chirilmaydi. Muallif o'chsa, "O'chirilgan foydalanuvchi" ko'rinadi. Admin sharhni faqat sabab bilan, qayta tasdiqlab yashiradi va bu auditga yoziladi.
  - 6-band: Mini App'da "Do'konlar qanday tartiblanadi" sahifasi.

## Taklif: pilotdan oldin kod ishi

**Kichik kod ishlari, bitta to'lqin (Q):**
- 1-band: do'konga pulni hisobvaraqqa o'tkazish;
- 2-3-band: hujjatlar, rozilik va 30 kunlik e'lon;
- 4-band: "Sotuvchi haqida" bloki;
- 5-band: sharhlarni saqlash;
- 6-band: tartiblash sahifasi;
- 7-8-band: cheklangan mahsulot belgisi va hujjat yuklash.

Hujjatlar matnlari va shartnoma yuristdan keladi.
