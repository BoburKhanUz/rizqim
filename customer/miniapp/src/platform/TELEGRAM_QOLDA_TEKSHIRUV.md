# Telegram'da qo'lda tekshiruv (C1-W1 merge'dan oldin)

Nega kerak: avtomatik testlar soxta Telegram bilan ishlaydi. Platforma adapteri kodni ko'chirdi, xulq o'zgarmasligi
kerak. Buni faqat haqiqiy Telegram ko'rsatadi.

Qayerda: sinov boti orqali, to'rt joyda — **Android**, **iPhone**, **Telegram Desktop**, **web.telegram.org**
(brauzerda). Farq topilsa: qurilma, Telegram versiyasi, skrinshot.

Taqqoslash uchun yonida eski versiya (merge'dan oldingi) ochiq tursin.

## Eng kam tekshiruv (majburiy): avtomatik izlar ko'rsata olmaydigan 7 narsa

Avtomatik taqqoslash eski va yangi yig'ilish Telegram'ga bir xil buyruq yuborishini ko'rsatdi. Quyidagilarni esa
faqat haqiqiy Telegram ko'rsatadi. Shu yettitasi yetarli; pastdagi to'liq jadval ixtiyoriy.

| # | Nima qilinadi | Nima ko'rinishi kerak | Android | iPhone | Desktop | Web |
|---|---|---|---|---|---|---|
| A | Onlayn to'lov bilan buyurtma bering; ega hisobida balansni to'ldiring | To'lov sahifasi Telegram orqali ochiladi; qaytganda holat yangilanadi | ☐ | ☐ | ☐ | ☐ |
| B | Manzil qo'shing: "Mening joylashuvim" | Telegram joylashuv ruxsatini so'raydi; nuqta xaritada chiqadi | ☐ | ☐ | ☐ | ☐ |
| C | Savatni tozalang; saqlangan manzilni o'chiring | Telegram'ning o'z tasdiq oynasi chiqadi, ikkala tugma ishlaydi | ☐ | ☐ | ☐ | ☐ |
| D | Savatda "Buyurtma berish" tugmasini bosing (naqd to'lov) | Aynan bitta buyurtma paydo bo'ladi | ☐ | ☐ | ☐ | ☐ |
| E | To'liq ekranga o'tkazing, telefonni yonboshlating; yorliqlarni bosing | Kontent soat, kesik va Telegram tugmalari ostiga kirmaydi; yengil tebranish bor | — | ☐ | — | — |
| F | web.telegram.org da botdan ilovani oching, restoranga kiring, savatni oching | Ilova ochiladi; "orqaga" chiqadi, savatning o'z katta tugmasi bor va ishlaydi | — | — | — | ☐ |
| G | Ega: xodim taklif havolasini ulashing; mijoz: profilda "Do'stni taklif qilish" | Telegram'ning ulashish oynasi ochiladi, havola va matn bor | ☐ | ☐ | ☐ | ☐ |

## To'liq jadval (ixtiyoriy)

Vaqt bo'lsa, har qatorni Android, iPhone va Desktop'da belgilang.

| # | Nima qilinadi | Nima ko'rinishi kerak | Android | iPhone | Desktop |
|---|---|---|---|---|---|
| 1 | Botdan ilovani oching | Darhol kiradi, "Ulanmoqda..." uzoq turmaydi, bosh sahifa ochiladi | ☐ | ☐ | ☐ |
| 2 | Ilovani yoping va qayta oching | Yana darhol kiradi, savat va manzillar joyida | ☐ | ☐ | ☐ |
| 3 | Telegram mavzusini almashtiring (yorug' ↔ qorong'i), ilova ochiq turganda | Ilova rangi darhol almashadi; Telegram sarlavhasi va pastki tasmasi sahifa rangida | ☐ | ☐ | ☐ |
| 4 | Bosh sahifadan restoranga kiring | Telegram'ning "orqaga" tugmasi chiqadi; sahifada ikkinchi "orqaga" o'qi yo'q | ☐ | ☐ | ☐ |
| 5 | "Orqaga" ni bosing | Oldingi sahifaga qaytadi; bosh sahifada "orqaga" tugmasi yo'qoladi | ☐ | ☐ | ☐ |
| 6 | Pastki paneldagi to'rt yorliqni bosib chiqing | Har biri ochiladi, yengil tebranish bor (telefonda) | ☐ | ☐ | — |
| 7 | Savatga taom qo'shing, savatni oching | Sahifaning o'z to'q sariq tugmasi ("Buyurtma berish") chiqadi; Telegram'ning pastki tugmasi chiqmaydi. Izoh yozganda tugma klaviatura ustida turadi. Xodim ekranlarida Telegram'ning tugmasi chiqadi | ☐ | ☐ | ☐ |
| 8 | Savatdan chiqing | Katta tugma yo'qoladi | ☐ | ☐ | ☐ |
| 9 | Savatni tozalang; profilda saqlangan manzilni o'chiring (ikkalasi tasdiq so'raydi) | Telegram'ning o'z oynasi chiqadi, ikkala tugma ishlaydi | ☐ | ☐ | ☐ |
| 10 | Uzun ro'yxatni pastga va yuqoriga torting | Ilova pastga tortilib yopilib qolmaydi | ☐ | ☐ | — |
| 11 | Ilovani to'liq ekranga o'tkazing (Telegram menyusidan), telefonni yonboshlating | Kontent soat, kesik va Telegram tugmalari ostiga kirmaydi | ☐ | ☐ | — |
| 12 | Naqd to'lov bilan buyurtma bering | Buyurtma joylanadi, bitta buyurtma paydo bo'ladi | ☐ | ☐ | ☐ |
| 13 | Onlayn to'lov bilan buyurtma bering | To'lov sahifasi Telegram orqali ochiladi; qaytganda "to'lov kutilmoqda" ko'rinadi | ☐ | ☐ | ☐ |
| 14 | Manzil qo'shing: "Mening joylashuvim" | Telegram joylashuv ruxsatini so'raydi; nuqta xaritada chiqadi | ☐ | ☐ | ☐ |
| 15 | Xaritaning pastidagi "OpenStreetMap" havolasini bosing | Havola tashqarida ochiladi, ilova o'z joyida qoladi | ☐ | ☐ | ☐ |
| 16 | Buyurtmalar: chek havolasini bosing; kuryer hisobida buyurtma manzilidagi xaritani bosing | Tashqarida ochiladi, ilova o'z joyida qoladi | ☐ | ☐ | ☐ |
| 17 | Profil: hujjat havolasini (Foydalanish shartlari) bosing | Tashqarida ochiladi | ☐ | ☐ | ☐ |
| 18 | Profil: "Do'stni taklif qilish" | Telegram'ning ulashish oynasi ochiladi, havola va matn bor | ☐ | ☐ | ☐ |
| 19 | Restoran havolasi bilan oching (`t.me/<bot>?startapp=s_<uuid>`) | O'sha restoran sahifasi ochiladi; "orqaga" bosilsa bosh sahifa, qayta sakramaydi | ☐ | ☐ | ☐ |
| 20 | Telegram tili rus yoki ingliz bo'lgan yangi hisob bilan oching | Ilova o'sha tilda ochiladi | ☐ | ☐ | ☐ |
| 21 | Shu qurilmada ikkinchi Telegram hisobi bilan oching | Boshqa odamning savati, manzili va buyurtmalari ko'rinmaydi; birinchi hisobga qaytganda o'ziniki joyida | ☐ | ☐ | ☐ |
| 22 | Ilovani 11 daqiqa ochiq qoldiring, keyin sahifani yangilang (Desktop: o'ng tugma → Reload) | Ishlayveradi; kirish tugagan bo'lsa "Ilovani yopish" ekrani, tugma ilovani yopadi | ☐ | ☐ | ☐ |
| 23 | Internetni o'chiring | "Aloqa yo'q" to'liq ekrani; internet qaytsa ilova davom etadi | ☐ | ☐ | ☐ |
| 24 | Ilovani fonga oling, 1 daqiqadan keyin qayting (faol buyurtma bilan) | Buyurtma holati yangilanadi | ☐ | ☐ | ☐ |
| 25 | Xodim hisobi bilan oching: egasi, menejer, kuryer | Har biri o'z bosh sahifasiga tushadi; sahifalar ochiladi | ☐ | ☐ | ☐ |
| 26 | Egasi: Xodimlar → taklif havolasini ulashish | Telegram'ning ulashish oynasi ochiladi | ☐ | ☐ | ☐ |
| 27 | Egasi: To'lovlar → balansni to'ldirish | To'lov sahifasi Telegram orqali ochiladi | ☐ | ☐ | ☐ |
| 28 | Mini App manzilini oddiy brauzerda oching | "Telegram Mini App — Bot orqali ochish" ekrani | — | — | ☐ |
| 29 | Ilovani yarim ochilgan oynada oching (yuqoriga tortmang), savatga kiring va izoh yozing; keyin oynani tortib to'liq oching | Tugma va bo'limlar ko'rinib turgan joyning oxirida; yozganda tugma klaviatura ustida; tortayotganda sakramaydi | ☐ | ☐ | — |

Qo'shimcha, imkon bo'lsa: eski Telegram (Bot API 7.7 dan past) o'rnatilgan bitta Android telefonda 1, 4, 5, 7 va 9-qatorlar
— u yerda Telegram tugmalari o'rniga sahifa ichidagi tugma va oynalar chiqishi kerak, xato bo'lmasligi kerak.

Natija: majburiy 7 qator (A–G) belgilangan va eski versiyadan farq yo'q bo'lsa — merge qilish mumkin. Bitta farq ham
bo'lsa — merge to'xtaydi.
