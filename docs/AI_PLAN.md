# AI yordam beradigan joylar: umumiy reja

> Holat: **1, 2 va 3-ishlar qurilmoqda** (1-ish: [MENU_PHOTO_PLAN.md](MENU_PHOTO_PLAN.md); 2 va 3 ni biznes egasi 31.12.2026 da
> tasdiqladi). 4–6-ishlar loyiha: dizayni kanvasda chizildi, biznes egasi tasdiqlagach quriladi. 31.12.2026.

## 1. Hamma ish uchun umumiy qoidalar

1. **Raqamni tizim hisoblaydi.** AI rasmdan o'qiydi va matn yozadi. Pul, qoldiq, foyda va tannarxni hech qachon hisoblamaydi.
2. **Odam tasdiqlaydi.** AI yozgan narsa «Saqlash», «Kirim qilish» yoki «Yuborish» bosilmaguncha hech qayerga tushmaydi. Avtomatik javob yo'q.
3. **To'lov, qaytim, chek, smena va pul qaytarishga aralashmaydi.**
4. **Ishlamay qolsa, ish to'xtamaydi.** Har joyda hozirgi qo'lda kiritish yo'li qoladi. Xizmat javob bermasa, oddiy ekran ochiladi.
5. **Shaxsiy ma'lumot yuborilmaydi.** Ism, telefon, manzil, buyurtma raqami so'rovga qo'shilmaydi. Erkin matndagi telefon raqami yuborishdan
   oldin yashiriladi. Mijoz ismini javobga server o'zi qo'yadi.
6. **Boshqa odam yozgan matn buyruq emas.** Sharh, shikoyat, qog'oz va qidiruv matni so'rovda alohida ajratilgan ma'lumot bo'lib boradi. Javob faqat
   belgilangan shaklda qabul qilinadi va serverda qayta tekshiriladi.
7. **Bosish kam bo'lsin.** Tizim o'zi biladigan narsani so'ramaydi: taxminini yozib qo'yadi va qatorni sariq qiladi. Alohida savol ekrani yo'q.
   Bo'sh joy faqat taxmin qilib bo'lmasa qoladi. Taxmin hech qachon yashirin bo'lmaydi.
8. **Har ish alohida kalit bilan yoqiladi**, boshida hammasi o'chiq. Avval bitta restoranda sinaladi.
9. **Xarajat chegarasi**: restoran bo'yicha kunlik, platforma bo'yicha kunlik va oylik. Har so'rovning hajmi yozib boriladi (matni emas).
10. Model nomi va kaliti faqat server sozlamasida turadi. Umumiy qism (so'rov yuborish, chegara, jurnal, xatolar) menyu ishida quriladi,
   qolganlari shundan foydalanadi.

## 2. Tartib

| Tartib | Ish | AI kerakmi | Nega shu o'rinda |
|---|---|---|---|
| 1 | Menyuni rasmdan kiritish | Ha | Yangi restoranni ulash tezlashadi. Qurilmoqda |
| 2 | Omborga kirimni rasmdan | Ha | O'qish qismi tayyor bo'ladi, qo'l mehnati har kuni takrorlanadi |
| 3 | Hisobotni tushuntirish | **Yo'q** | Sabablarni tizim aniq hisoblaydi, jumlalar tayyor qolip. Bepul va xatosiz |
| 4 | Taom matni va tarjimasi | Ha | Menyu kiritilgandan keyin kerak bo'ladi |
| 5 | Shikoyat va sharhlar | Javob matni uchun | Avval sharhga javob berish imkonining o'zi quriladi: hozir u yo'q |
| 6 | Mijozga maslahat | Ha | Restoran va buyurtma ko'paygach foydali. Bitta restoranda ma'nosi kam |

2 va 3 parallel qurilishi mumkin: biri kirim, ikkinchisi hisobot fayllarida. 4 menyu ishidan keyin boshlanadi, chunki ikkalasi menyu
sahifasini o'zgartiradi.

## 3. Omborga kirimni rasmdan (2-ish)

**Hozir.** Kirim qatorma-qator qo'lda yoziladi: masalliq, miqdor, birlik, to'langan summa. Bittada 50 qatorgacha. Hujjat raqami, yetkazib beruvchi,
qop yoki quti og'irligi saqlanmaydi. Ro'yxatda yo'q masalliq alohida qo'shiladi.

**Bo'ladi.** Nakladnoy yoki bozorchining qo'lda yozgan ro'yxati rasmga olinadi. Qatorlar ombordagi masalliqlarga moslanadi, aniq bo'lmagan joyi
sariq bilan belgilanadi, jami qog'ozdagi jami bilan solishtiriladi. Yo'l uch bosish: «Rasmdan kiritish», rasmga olish, «Omborga kirim qilish».

Qoidalar:
- **Miqdorni server hisoblaydi.** AI qog'ozdagini beradi: «2 мешок», «25 кг», «900 000». 2 × 25 = 50 kg ni server chiqaradi.
- **Qator tekshiruvi:** miqdor × narx = summa chiqmasa, shu qator so'raladi. Qatorlar yig'indisi qog'ozdagi jamidan farq qilsa, farqi ko'rsatiladi.
- **Qop og'irligi so'ralmaydi, topiladi:** avval qog'ozdan, keyin xotiradan, keyin oxirgi narxdan (300 000 so'mlik qop, kilosi 6 000 so'm edi, demak
  50 kg). Oxirgi narxdan topilgani sariq bo'ladi va bosib o'zgartiriladi. Hech biri bo'lmasa, qatorda bo'sh katak turadi.
- **Qo'lda tuzatilgan son** olinadi (30 emas, 28), qator sariq bo'ladi.
- **Har masalliq o'z o'lchovida so'raladi.** Ko'kat bog'lamda, tuxum donada, go'sht kiloda. Omborda bor masalliqda o'lchov ma'lum. Yangi masalliqda
  o'lchov qog'ozdan olinadi (кг, л, шт, пучок), qatorni bosib o'zgartirsa bo'ladi. Bog'lam hisobda dona kabi yuradi, ekranda «bog'lam» deb yoziladi va retseptda
  «0,5 bog'lam» deb yozsa bo'ladi. Bozorchi goh bog'lamda, goh kiloda olib kelsa, bir bog'lam necha gramm ekani bir marta so'raladi. Qog'ozda o'lchov yozilmagan bo'lsa, qatorning o'zida «bog'lam | kg» tanlanadi,
  tizim shu restoranning oxirgi tanlovini eslab qoladi.
- **Nomlar eslab qolinadi:** «Говядина б/к» bir marta «Go'sht (mol, suyaksiz)»ga bog'lansa, keyingi safar so'ralmaydi. Bu ro'yxat har restoranning o'ziniki.
- **Yangi masalliq o'zi qo'shiladi**, alohida tugma bosilmaydi. Qatorda «Yangi masalliq bo'lib qo'shiladi» deb yozib turadi. Ro'yxatda o'xshash nom
  bo'lsa («Помидор» va «Pomidor»), yangisi ochilmaydi, boriga bog'lanadi. Masalliq faqat «Omborga kirim qilish» bosilganda yaratiladi. Kirim qilish
  huquqi yetarli: hozir masalliq yaratish uchun tannarx huquqi ham kerak, shu yo'lda faqat nomi va o'lchovi yaratiladi, jurnalga yoziladi.
- **Narx tekshiruvi:** hozirgi «3 barobardan ko'p farq» tekshiruvi savol oynasi emas, qatordagi sariq yozuv bo'ladi. Birinchi marta kelgan masalliqda
  solishtirishga narx yo'q, uning qatori ham doim sariq.
- **Bir qog'oz ikki marta kiritilmasin:** hujjat raqami, sanasi va jami bir xil kirim bo'lsa, ogohlantiriladi. Taqiqlanmaydi.
- **Kirim hozirgi yo'l bilan yoziladi** (`StockReceipts`): o'rtacha narx, bekor qilish va takrorlanishdan himoya o'zgarmaydi. Hammasi bitta amalda:
  yo to'liq yoziladi, yo hech narsa.
- Pul summalarini faqat tannarxni ko'rish huquqi bor odam ko'radi, xuddi hozirgidek.

Yangi saqlanadigan narsa: o'qilgan qog'oz (menyudagi kabi, rasm 30 kundan keyin o'chadi), nom va qop og'irligi xotirasi, kirimda hujjat raqami, sanasi
va yetkazib beruvchi nomi (oddiy matn). Yetkazib beruvchilar bilan qarz hisobi bu ishga **kirmaydi**.

## 4. Hisobotni tushuntirish (3-ish)

**Hozir.** Kunlik Telegram xabari bor (23:30), foyda alohida xabar. Foyda hisobotida oldingi davr bilan solishtirish yo'q. Stop-list yozuvi olib
tashlangach o'chadi, ya'ni taom qachon tugagani keyin bilinmaydi.

**Bo'ladi.** «Kechagi kun» sahifasi va shu xabarga «Nega kamaydi / Nega ko'paydi» qismi.

- Solishtirish: **o'tgan haftaning shu kuni**. Bayram yoki yopiq kun bo'lsa, undan oldingi hafta.
- Sabablar foyda farqini **to'liq** bo'lib chiqadi: taom ko'p yoki kam sotilgani, sotuv narxi, chegirma, tannarx. Yig'indisi doim umumiy farqqa teng.
  Bir pul ikki sababda sanalmaydi.
- Eng katta 3–4 ta sabab ko'rsatiladi, qolgani «Boshqa sabablar» bo'lib bitta qatorda turadi.
- «Lag'mon 14:10 da tugadi» degan gap faqat stop-list tarixida shunday yozuv bo'lsa chiqadi. Buning uchun **stop-list tarixi** qo'shiladi.
- Retsepti yo'q taomlar ko'p bo'lsa (qamrov 50% dan past), foyda sababi aytilmaydi, o'rniga tushum bo'yicha tushuntiriladi.
- Tannarxni ko'rish huquqi bo'lmagan odam faqat tushum qismini ko'radi.

**AI ishlatilmaydi.** Sabablar cheklangan, jumlalar tayyor qolipdan yoziladi. Erkin savol berish («Qaysi kuni eng foydali?») keyinroq, shu hisob-kitob
ustiga qo'shilishi mumkin.

## 5. Taom matni va tarjimasi (4-ish)

**Hozir.** Taomda bitta nom va bitta tavsif bor, restoran qaysi tilda yozsa, hamma shuni ko'radi. Mijoz ilovasining o'zi uch tilda.

**Bo'ladi.** Nom va tavsif uch tilda. Mijoz o'z tilidagisini ko'radi, tarjimasi yo'q bo'lsa, asli ko'rinadi.

- **Tarkibni o'ylab topmaydi.** Manba: retseptdagi masalliqlar yoki xodim yozgan tarkib. Ikkalasi ham bo'lmasa, matn yozilmaydi va tarkibi so'raladi.
  Allergiyasi bor mijoz uchun bu muhim.
- «Eng mazali», «foydali», «parhez», «halol» kabi da'volar yozilmaydi, xodimning o'zi yozgan bo'lsa ham AI ko'paytirmaydi.
- Retsept masalliqlaridan faqat nomi olinadi: miqdor va tannarx yuborilmaydi va yozilmaydi.
- Taom nomi yoki tarkibi o'zgarsa, tarjimasi «yangilash kerak» deb belgilanadi, o'zi almashib qolmaydi. Odam tuzatgan matn ustidan yozilmaydi.
- **Chek, oshxona cheki, fiskal chek va eski buyurtmalarda** nom o'zgarmaydi: u yerda doim restoran yozgan asl nom.
- Bo'lim nomlari va qo'shimchalar ham tarjima qilinadi (qo'shimchalarda ruscha nom joyi bor, lekin mijozga hali ko'rsatilmaydi).

## 6. Shikoyat va sharhlar (5-ish)

**Hozir.** Shikoyatga restoran javob yozadi, mijozga xabar boradi. Sharhlarni (yulduz va izoh) hamma mijoz ko'radi, lekin restoran panelda
sharhlar ro'yxatini **ko'rmaydi va javob bera olmaydi**.

**5a, AI'siz:** panelda «Sharhlar» sahifasi, bitta sharhga bitta javob, javob mijoz ilovasida sharh ostida ko'rinadi va sharh egasiga xabar boradi.
RIZQIM qonuniy sabab bilan javobni ham yashira oladi, xuddi sharhdagi kabi.

**5b, AI bilan:** javob matni tayyor turadi, xodim o'qib, tuzatib yuboradi. Sharhlar mavzusi bo'yicha sanaladi (kechikish, mazasi, porsiyasi).

- Javobda pul, chegirma, sovg'a yoki muddat **va'da qilinmaydi**. Kerak bo'lsa, xodim o'zi qo'shadi.
- Dalil faqat buyurtmaning o'zidan: necha daqiqada yetgani, qancha kutgani. Bilmagan narsani («oshpaz bilan gaplashdik») yozmaydi.
- Zaharlanish, allergiya, jarohat yoki tahdid haqidagi shikoyatga tayyor javob **berilmaydi**: rahbar o'zi javob beradi, RIZQIM ham ko'radi.
- Mavzu bo'yicha sanoq 10 tadan kam sharhda ko'rsatilmaydi.

Shu ishda topilgan kamchilik: restoran shikoyatga umuman javob bermasa, mijoz uni RIZQIM'ga oshira olmaydi (oshirish faqat javobdan keyin ochiladi).
Taklif: 24 soat javob bo'lmasa, oshirish ochilsin. Bu AI'ga bog'liq emas.

## 7. Mijozga maslahat (6-ish)

**Hozir.** Qidiruv telefonning o'zida, yuklangan 50 ta taom ichida so'z bo'yicha ishlaydi. Serverda qidiruv yo'q.

**Bo'ladi.** Shu qidiruv maydoniga oddiy gap yozilsa («4 kishiga 200 minggacha»), tayyor to'plamlar chiqadi. Yangi tugma yoki suhbat oynasi qo'shilmaydi.

- AI faqat gapni tushunadi: 4 kishi, 200 000 so'mgacha, go'shtsiz. **Taomni server tanlaydi**: ochiq, yetkazib beradigan, tugamagan, narxi hozirgi.
- Bitta to'plam doim bitta restorandan (savat qoidasi). Summa yetkazish bilan birga ko'rsatiladi va byudjetdan oshmaydi, eng kam buyurtma summasi hisobga olinadi.
- Necha kishiga yetishi taxminiy, chunki taomda bunday ma'lumot yo'q. Ekranda shunday yoziladi.
- «Go'shtsiz» faqat tarkibi ma'lum taomlardan tanlanadi. **Allergiya haqidagi savolga taom tavsiya qilinmaydi**, restorandan so'rash aytiladi.
- Tavsiyada pullik o'rin yo'q.
- Oddiy so'z («burger») AI'ga bormaydi, hozirgidek darrov qidiriladi.

Boshlash sharti: kamida 10 ta faol restoran. Undan oldin serverdagi oddiy qidiruvning o'zi yetadi.

## 8. Tekshirish

- Har ish uchun namuna to'plami: menyuda haqiqiy rasmlar, omborda 10 ta nakladnoy va 10 ta qo'lda yozilgan ro'yxat, matnlarda 50 ta taom,
  sharhlarda 100 ta sharh. To'plam natijasi yozib boriladi, model o'zgarsa, qaytadan o'lchanadi.
- Yoqish sharti: omborda noto'g'ri o'qilib, **ogohlantirilmay o'tgan** son bo'lmasin; matnlarda tarkibda yo'q masalliq bo'lmasin; javoblarda bitta ham
  pul va'dasi bo'lmasin.
- Testlarda va CI'da haqiqiy xizmat chaqirilmaydi, o'rniga soxta javob beruvchi ishlaydi.

## 9. Yoqishdan oldin biznes egasidan kerak

1. AI xizmatida hisob ochish. Kalitni serverga biznes egasi o'zi qo'yadi, suhbatga yozilmaydi.
2. 10 tacha haqiqiy nakladnoy yoki bozor ro'yxatining rasmi (ism va telefonlarni yopib).
3. Yurist: mijozning shikoyat va sharh matnini chet eldagi xizmatga yuborish maxfiylik matnida qanday yozilishi kerak. 5b javobsiz yoqilmaydi.
   Ombor, taom matni va menyuda mijoz ma'lumoti yo'q. Nakladnoyda yetkazib beruvchining ismi yoki telefoni bo'lishi mumkin, shu ham so'raladi.
