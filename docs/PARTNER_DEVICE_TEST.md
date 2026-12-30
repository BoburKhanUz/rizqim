# Hamkor ilovasi: telefonda sinash

Bu qo'llanma dasturchi bo'lmagan odam uchun. Yangi buyurtma signali haqiqiy telefonda eshitilishini tekshiramiz. Har sinovda: nima qilinadi, nima
bo'lishi kerak va natija katagi. Katakka **✓** (bo'ldi), **✗** (bo'lmadi) yoki raqam yoziladi. Bo'lmasa, nima ko'rganingizni bir gap bilan yozing.

Hammasi bir kunda qilinmaydi. Bitta telefonga taxminan ikki kun ketadi (bitta tun kerak).

## 1. Nima kerak

- **Telefonlar**: Xiaomi (Redmi, POCO), Samsung, Tecno yoki Infinix, va bitta **Android 12 yoki eskisi**. Har telefonga shu hujjatning alohida nusxasi.
- **Ikkinchi telefon**: u ham ilovaga kirgan (boshqa xodim), «to'xtatish» sinovlari uchun. Uchinchi telefondan mijoz bo'lib buyurtma beriladi.
- **Sinov restorani** va uning ikki xodimi (menejer). Haqiqiy do'konda sinalmaydi.
- **Sinov ilovasi**: nomida `field-test` bor APK. Uni [MOBILE_RELEASE.md](MOBILE_RELEASE.md) 5-bo'lim bo'yicha dasturchi yoki egasi yig'adi.
- **Serverdagi yordamchi**: sizning xabaringiz bilan sinov signallarini yuboradi (6-bo'lim). U yuboradigan signal buyurtma emas.

| Telefon | Yozing |
|---|---|
| Model va Android versiyasi | |
| Ilova yig'ilishi («Versiya …») | |
| Kim, qachon sinadi | |

## 2. Tayyorlash

1. Eski «Rizqim Hamkor» bo'lsa, o'chiring. APK faylni oching, telefon so'rasa «Noma'lum manbadan o'rnatish»ga ruxsat bering. Avval nomida
   `arm64-v8a` borini, u o'rnatilmasa `armeabi-v7a` ni.
2. Ilovani oching: telefon raqami → «Kod olish» → SMS kod → «Kirish». Bildirishnomaga ruxsat bering.
3. Pastdagi versiyada **field-test** yozuvi bo'lsin. Bo'lmasa, noto'g'ri fayl: to'xtang.
4. Sariq yozuvdagi «Signalni sozlash» → «Sinashni boshlash» → ekranni **darhol qulflang** → 15 soniyada chaladi → «Eshitdim».
5. ⚙ → «Signal sinovi» ni oching. «Server ulangan» va «Push yoqilgan» yozuvi bo'lsin. «Qurilma: …» raqamini serverdagi yordamchiga yuboring.
6. «Sinov rejimi»: «Budilnik yo'li» va «V1 (kanal)» tanlangan bo'lsin.

| Sinov | Bo'lishi kerak | Natija |
|---|---|---|
| Birinchi sinov signali | Qulflangan ekranda chaldi, ilova «Tayyor…» dedi | |

## 3. Hisobli sinovlar (yordamchi signal yuboradi)

Har sinovda bir xil tartib:

1. «Signal sinovi» sahifasida «Yangi yugurish» → «Tozalash».
2. «O'lchov» ro'yxatidan sinovni, pastidan «Zavod sozlamalari» yoki «Yo'riqnomadan keyin»ni tanlang.
3. Yordamchiga yozing: «boshladim». U aytgan sondagi signalni yuboradi (har 2–7 daqiqada bittadan).
4. **Eshitgan** signallaringizni qog'ozga belgilab boring: ilova ovoz chiqqanini o'zi bila olmaydi.
5. Tugagach «Yangilash», keyin «Natijani ulashish» → Telegram → yordamchiga. **Keyingi sinovdan oldin yuboring.**

«Hisob» dagi `10 s / 15 s / 30 s ichida` satri kerakli raqamni ko'rsatadi.

**Ikki marta o'tkaziladi.** 1-marta: telefon sozlamasiga tegilmaydi («Zavod sozlamalari»). Keyin «Signalni tekshirish» sahifasidagi telefon yo'riqnomasi
bajariladi va o'sha sinov qaytariladi («Yo'riqnomadan keyin»). Signal eshitilmagan sinovlar yana bir marta «V2 (xizmat)» rejimida o'tkaziladi.

| № | Nima qilinadi | O'tdi, agar | Zavod | Keyin | V2 |
|---|---|---|---|---|---|
| 3.1 | «Uy» tugmasini bosing, ekranni o'chiring. 2 soat tegmang. **30 signal** | 29 tasi 10 soniyada | | | |
| 3.2 | So'nggi ilovalardan ilovani surib tashlang, ekranni o'chiring. 2 soat. **30 signal** | 28 tasi 15 soniyada | | | |
| 3.3 | Tunda 8 soat stol ustida, quvvatsiz. Ertalab **5 signal** | 5 tasi 30 soniyada | | | |
| 3.4 | Batareya tejash rejimini yoqing, ekran o'chiq. **30 signal** | 27 tasi keldi | | | |
| 3.5 | Telefonni o'chirib yoqing, qulfini oching, ilovani **ochmang**. **5 signal** | nechta kelganini yozing | | | |
| 3.6 | Telefonni o'chirib yoqing, qulfini **ochmang**. **3 signal**, keyin qulfni oching, yana 3 ta | nechta kelganini yozing | | | |
| 3.7 | Faqat Android 12 va eskisi, yordamchi kompyuter bilan (6-bo'lim). Ilova «kam ishlatiladigan» guruhda, 10 daqiqalik signal, kuniga 3 marta | 80% keldi | | | |

3.1 dan keyin «Hisob» da `Flutter dvigatelisiz / dvigatel bilan` satrini yozing: ____ (3.2 da birinchi raqam katta bo'lishi kerak).

## 4. Telefon holatlari (sinov signali bilan)

Bitta signal uchun: «Signal sinovi» → «Serverdan sinov signali so'rash» → ekranni qulflang → 15 soniyada chaladi.

| № | Nima qilinadi | Bo'lishi kerak | Natija |
|---|---|---|---|
| 4.1 | Telefonni **jim**, keyin **tebranish** rejimiga qo'ying | Ikkalasida ham ovoz chiqadi | |
| 4.2 | «Bezovta qilmang»ni yoqing | Ovoz **yo'q**, bildirishnoma ko'rinadi. Ilovada qizil ogohlantirish | |
| 4.3 | 4.2 ni takrorlang, avval sinov sahifasida «Ilovaning "Bezovta qilinmasin" tekshiruvi»ni o'chiring | Telefon o'zi nima qildi, yozing. Keyin qayta yoqing | |
| 4.4 | Qulflangan ekranga qarang | Bildirishnoma to'liq ko'rinadi, bosilsa ilova ochiladi | |
| 4.5 | Oshxonada, 5 metrdan tinglang | Baland, SMS ovoziga o'xshamaydi | |
| 4.6 | Signal paytida quvvat tugmasini, keyingisida ovoz tugmasini bosing | Ovoz o'chdimi va keyingi signalda yana chaldimi, yozing | |
| 4.6b | V2 rejimida uch marta: signal paytida servis bildirishnomasini bosing; uni surib tashlang; ilovani oching | Har safar ovoz o'chadi, keyingi takror yana chaladi | |
| 4.7 | Simli, keyin Bluetooth quloqchin ulang | Telefon karnayidan ham eshitiladimi, yozing | |
| 4.8 | Budilnik ovozini nolga tushiring | Eshitilmaydi. Ilovada bir daqiqada qizil ogohlantirish chiqadi, ovoz ko'tarilsa yo'qoladi | |
| 4.9 | Telefon sozlamasida ilova signalining ovozini o'chiring («Kanal sozlamalari») | Ilova «Signal o'chiq» deydi | |
| 4.10 | Bildirishnomaga ruxsatni olib tashlang. Bir marta V1, bir marta V2 rejimida | Ko'rinmaydi. V2 da ovoz chiqdimi, yozing | |
| 4.11 | Telefon soatini qo'lda 1 soat oldinga, keyin 1 soat orqaga suring | Odatdagidek chaladi | |
| 4.12 | Soatni 20 soniyaga xato qiling, natijani ulashing | Odatdagidek. «Soat: server bilan farq» 20000 atrofida | |
| 4.13 | Telefon sozlamasida ilovani «Majburan to'xtatish» (Force stop) | Signal **kelmaydi**, ilova ochilgach keladi | |
| 4.14 | «Ekran qulfi»ni olib tashlab, «Signalni sinash»ni o'tkazing | «Telefonimda ekran qulfi yo'q, eshitdim» tugmasi chiqadi | |
| 4.15 | Ilovani ochiq qoldirib ekranni qulflang, «Signalni sinash» | 5 soniya emas, 45 soniyagacha chaladi | |
| 4.16 | Yangi sinov APK'sini eskisi **ustidan** o'rnating | Kirish va sozlamalar joyida, signal chaladi | |
| 4.17 | Ilovani o'chirib qayta o'rnating, kiring | Signal yana keladi | |
| 4.18 | «Signalni tekshirish» sahifasidagi har tugmani bosing | Aytilgan sozlama ochiladi. Yo'riqnomadagi nomlar telefondagi bilan bir xil. Farqini yozing | |

## 5. Haqiqiy buyurtma bilan (sinov do'koni)

Mijoz telefonidan naqd buyurtma bering. Naqd buyurtmada kassa ishlab tursa, signal 15 soniya kechikadi.

| № | Nima qilinadi | Bo'lishi kerak | Natija |
|---|---|---|---|
| 5.1 | Ilova surib tashlangan, ekran qulflangan. Buyurtma bering | Telefon chaladi; bosilganda buyurtma ochiladi | |
| 5.2 | 3 daqiqa javob bermang | Ovoz uzilmaydi yoki har 30 soniyada yana chaladi va **pasaymaydi** | |
| 5.3 | Ikkinchi telefonda «Qabul qilish»ni bosing (birinchisi 1 soat tegilmagan) | Birinchisi 5 soniyada jim va «… qabul qildi» yozuvi. Bo'lmasa eng ko'pi 75 soniyada: necha soniya, yozing | |
| 5.4 | Birinchi telefonda internetni o'chiring, buyurtma bering, ikkinchisida qabul qiling, keyin internetni yoqing | Birinchisi **chalmaydi** | |
| 5.5 | Ketma-ket ikki buyurtma bering, bittasini qabul qiling | Ikkinchisi chalishda davom etadi | |
| 5.6 | Ilova **ochiq** turganda buyurtma bering | Bitta ovoz (ikkita emas), signal oynasi ochiladi, ovoz uzilmaydi | |
| 5.7 | 5.6 paytida «Uy» tugmasi; keyingisida quvvat tugmasi; keyingisida ilovani surib tashlash | Necha soniya jim turib yana chalganini yozing | |
| 5.8 | Bildirishnoma chalib turganda ilovani oching | Ovoz ikkilanmaydi, oyna joyida | |
| 5.9 | Ro'yxatni bosib turgan paytda buyurtma kelsin | Tasodifiy bosish buyurtmani qabul qilib yubormaydi; tugmalar «qotib» qolgandek emas | |
| 5.10 | Telefonda gaplashayotganda buyurtma keldi. Keyin Telegram qo'ng'irog'ida ham | Suhbatda ovoz yo'q, tebranish bor. Suhbat tugagach yana chaladi | |
| 5.11 | Signal chalayotganda sizga qo'ng'iroq bo'lsin | Qo'ng'iroq eshitiladi. Signal suhbatga aralashdimi, yozing | |
| 5.12 | Signal chalayotganda «Bezovta qilmang»ni yoqing: ilova ochiq, keyin yopiq. Jadval bo'yicha yoqilishini ham sinang | Ochiqda darhol jim va sababi yozilgan. Yopiqda necha soniyada jim, yozing (eng ko'pi 45) | |
| 5.13 | Telefonni samolyot rejimiga qo'ying, «Chiqish», ilovani surib tashlang, samolyot rejimini o'chiring, buyurtma bering | Chalmaydi. Qayta kirilsa, chaladi | |
| 5.14 | «Ishda emasman» → «2 soatga», buyurtma bering. Keyin «Ishga qaytdim» | Bu telefon chalmaydi, ikkinchisi chaladi. Qaytgach yana chaladi | |
| 5.15 | TalkBack'ni yoqing (Maxsus imkoniyatlar), buyurtma bering | Signal oynasi o'zi o'qiladi, tugmalari topiladi | |
| 5.16 | **To'langan** buyurtmani bekor qiling: buyurtma → «Bekor qilish», sababni tanlang | Pul bilan nima bo'lishi **oldin** yozilgan. Tugma faqat bosib turilganda ishlaydi. Yozilgani va bo'lgani bir xil | |
| 5.17 | 5.16 ni boshqa to'lov turlarida ham qiling (naqd, Click, Payme, Paylov, keshbek: do'konda bori) | Matn har safar haqiqatga mos | |

## 6. Serverdagi yordamchi uchun

```bash
docker compose exec -u www-data backend php artisan alerts:field-test <qurilma raqami> --count=30
```

Android 12 va eskisi (3.7), telefon kompyuterga USB bilan ulangan: `adb shell am set-standby-bucket uz.rizqim.partner rare`, signallar orasida
`adb shell am get-standby-bucket uz.rizqim.partner` bilan tekshiriladi. Oldindagi ilovaning yiqilishi: `adb shell am crash uz.rizqim.partner`, buyurtma
signali chalayotganda; keyingi takror taxminan 30 soniyada chalishi kerak: natija ____.

Natijalar PHASE8_PLAN 4.8 jadvaliga ko'chiriladi. Qaror «Yo'riqnomadan keyin» natijasi bo'yicha: V1 o'tgan model V1 da qoladi; o'tmagani V2 ga;
ikkalasi o'tmagan model qo'llanmada aytiladi.

| Reja qatori | Bu yerda |
|---|---|
| 4.8 jadvali (H0-T), D1 | 3.1–3.7, 4.1–4.4, 4.11, 5.1–5.4 |
| P7 (ketma-ket signalda ovoz pasayishi), D2 | 5.2, 5.3 |
| H1-A4 (tekshiruvlar, sinov, yo'riqnomalar) | 2-bo'lim, 4.8–4.10, 4.14, 4.15, 4.18, 5.6–5.15 |
| D8 (to'langan buyurtmani bekor qilish) | 5.16, 5.17 |
| H3-4 (iPhone) | kirmaydi: iPhone ilovasi hali yo'q |

`partner/mobile/ALERT_NOTES.md` dagi 1–38 bandlar shu jadvallarda. Faqat 11-bandning bir qismi sinalmaydi: ilova bir marta ham ochilmagan
telefon — unga kirilmagan, signal bormaydi.

## 7. Yakun

| Savol | Javob |
|---|---|
| Bu telefonni ishda ishlatsa bo'ladimi? (ha / yo'riqnomadan keyin / yo'q) | |
| Eng yomon ko'rilgan narsa | |
| Natijalar yuborildimi (har sinov alohida) | |
