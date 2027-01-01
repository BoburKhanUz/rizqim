# Play Console javoblari: hamkor va kuryer ilovasi (qoralama)

Kim uchun: ilovani Play'ga qo'yadigan odam. Inglizcha matnlar konsolga ko'chirish uchun. Fayl qanday chiqadi:
[MOBILE_RELEASE.md](MOBILE_RELEASE.md). Mijoz ilovasining javoblari: [CUSTOMER_APP.md](CUSTOMER_APP.md), 6 va 7-bo'limlar.

Javoblar 29.12.2026 da koddan va tayyor APK/AAB manifestidan olingan, Google sahifalari o'sha kuni o'qilgan (9-bo'lim). **Play Console'ga
kirib tekshirilmagan**: konsoldagi savollar tartibi boshqacha bo'lishi mumkin. Ma'lumot va maxfiylik haqidagi javoblarda oxirgi so'z yuristda.

## 1. Yuborishdan oldin hal bo'lishi shart

| # | Nima | Nega | Kim |
|---|---|---|---|
| 1 | Tekshiruvchining SMS'siz kirishi: sinov do'konida hisob ochish va serverda yoqish (2-bo'lim, «App access») | Google: bir martalik kod so'raydigan ilova uchun uni chetlab o'tadigan, doim ishlaydigan kirish beriladi. Kodi tayyor, **o'chiq turadi** | egasi, server sozlamasi |
| 2 | Yuqoridagi kirishni ikkala ilovada bir marta o'zingiz sinab ko'rish | Kirish ishlamasa ilova rad etiladi | egasi |
| 3 | `https://rizqim.uz/maxfiylik` matni | Ilovalarda havola **bor** (kirish ekrani va sozlamalar), lekin matnda bu ikki ilova, push tokeni va kuryer joylashuvi yo'q; «fonda kuzatmaymiz» degan gap esa kuryer ilovasiga to'g'ri kelmaydi. Yuristga loyiha: [drafts/maxfiylik-xodim-ilovalari.md](drafts/maxfiylik-xodim-ilovalari.md) | yurist, keyin dasturchi |
| 4 | Kuryer: joylashuv haqidagi tushuntirish ekrani («Joylashuvingiz», «Roziman» / «Hozir emas») | Ruxsat so'ralishidan oldin shart. K3 to'lqinida yozilgan, u asosiy kodga qo'shilmaguncha kuryer ilovasi Play'ga **yuborilmaydi** | dasturchi |
| 5 | Video (3 va 4-bo'limlar) | Fon servisi e'loni uchun | egasi, sinov do'koni bilan |

## 2. Ikkala ilovaga bir xil javoblar

| Bo'lim | Javob |
|---|---|
| Privacy policy | `https://rizqim.uz/maxfiylik` |
| Ads | No, my app does not contain ads |
| Advertising ID | No. Manifestda `AD_ID` ruxsati yo'q |
| Target audience | 18 and over (xodimlar uchun ish vositasi) |
| Content rating | So'rovnoma. Zo'ravonlik, qimor, kattalar uchun narsa yo'q; odamlar o'zaro yozishmaydi. Kuryerda: joylashuv boshqalarga ko'rsatiladi — **ha** |
| News, Health, Government | No |
| Financial features | "My app doesn't provide any financial features". Bu javobni hamma ilova beradi. Ilovada to'lov olinmaydi: faqat buyurtma to'lovining holati ko'rinadi |
| Category | Business |
| Countries | Uzbekistan |
| Full-screen intent (`USE_FULL_SCREEN_INTENT`) | **E'lon qilinmaydi**: ikkala ilovaning manifestida bu ruxsat yo'q |
| Background location (`ACCESS_BACKGROUND_LOCATION`) | **E'lon qilinmaydi**: ruxsat yo'q. Kuryerda fon servisi bor: 4-bo'lim |
| Target API | 36. 31.08.2026 dan yangi ilovaga shu talab |

### Hisobni o'chirish

Talab ilova **ichida hisob ochiladigan** ilovalarga tegishli. Bizda hisobni do'kon egasi ochadi, ilovada ro'yxatdan o'tish yo'q. Data safety
shaklidagi savolga: ilovada hisob ochilmaydi, kirish do'kon (ish beruvchi) ochgan hisob bilan. Shunga qaramay havola beriladi:

- Havola: `https://rizqim.uz/hisobni-ochirish`
- Izoh: *"Accounts are created by the store owner for their staff, not in the app. A staff member asks the store owner to remove the
  account, or writes to us using the contacts on this page."*

Sahifada «Restoran xodimi, menejeri yoki kuryeri bo'lsangiz» bo'limi bor (`#xodim`): xodim egasidan uni ro'yxatdan o'chirishni so'raydi, chunki
tizim xodim hisobini o'zi o'chirmaydi (do'kon yozuvlari unga bog'langan). Ikki bandini yurist tasdiqlaydi. Google bizni istisno deb hisoblashini faqat
ko'rik ko'rsatadi.

### App access: tekshiruvchining kirishi

Konsolda **All or some functionality is restricted** tanlanadi. Raqam va kod serverdagi sozlamadan olinadi, bu hujjatga ham, chatga ham **yozilmaydi**.

**Tayyorlash** (ikki ilova uchun alohida, xohlasangiz bittasini):

1. **Sinov restorani** oching: ichida haqiqiy mijoz, haqiqiy xodim va haqiqiy pul bo'lmasin. Unda `partner_app` (kuryer uchun `courier_app` ham) yoqilsin.
2. Jamoaniki bo'lgan ikki SIM raqam oling. Ular RIZQIM'da **hech qayerda** ishlatilmagan bo'lsin: na mijoz, na xodim, na boshqa do'konda.
3. Sinov do'koni egasi hamkor paneli → **Xodimlar** da **yangi menejer** (hamkor ilovasi) va **yangi kuryer** (kuryer ilovasi) qo'shadi, kirish raqami
   sifatida shu raqamlarni yozadi. Bu hisoblarga SMS yoki Telegram orqali **kirilmasin**: kirilgan hisob tekshiruvchiga ochilmaydi.
4. Serverda: `STAFF_APP_REVIEW_STORE_ID`, `PARTNER_APP_REVIEW_ENABLED=true`, `_PHONE`, `_CODE`, kuryerga `COURIER_APP_REVIEW_*`. Kod 6 raqam, tartibsiz
   (111111, 123456 kabisi rad etiladi), ikki ilovada har xil.
5. `php artisan app:check-production`: yoqilgani haqida **ogohlantirish** chiqadi, bu normal. **Xato** chiqsa, sababi yozilgan bo'ladi va kirish ishlamaydi.
6. Telefonda sinang, keyin raqam va kodni konsolga yozing.

**Tekshiruvdan keyin** `_ENABLED=false`, so'ng `docker compose up -d`: kirish yopiladi, tekshiruvchining ochiq sessiyalari ham tugaydi, telefoniga
buyurtma xabari bormaydi. Har tekshiruvda yangi kod. Google ilovani har
yangilanishda qayta tekshirishi mumkin: yangilanish yuborishdan **oldin** yana yoqing. Serverga kirib bo'lmasa, darhol yopish: sinov do'koni egasi
Xodimlar ro'yxatida shu odamning raqamini o'chiradi.

Bu hisob faqat buyurtma, stop-list, «Pauza», kunlik son va yetkazishni ko'radi: moliya, xodimlar va PIN'lar unga yopiq. Unga SMS yuborilmaydi.
Qoidalari: [AUTH.md](AUTH.md), «Do'kon tekshiruvchisi».

Hamkor:

> Sign in with the phone number and the 6-digit code below. The code is permanent; no SMS is sent. Username: +998… Password: ……
> The account is a manager of a demo store. "Buyurtmalar" is the order list, "Stop-list" switches dishes off, "Bugun" is the summary of the day.
> The language is changed in Settings (gear icon), section "Til". To hear the order alarm: Settings → "Alarm field test" → "Ask the server for a
> test alarm", lock the screen and wait 15 seconds.

Kuryer:

> Sign in with the phone number and the 6-digit code below. The code is permanent; no SMS is sent. Username: +998… Password: ……
> The account is a courier of a demo store. Start a shift on the first tab. Before the location permission the app explains what the location is
> used for. The demo store has one order ready to be delivered.

Yuborishdan oldin inglizcha tugma nomlarini telefonda solishtiring. Kirish ishlamay qolsa, ilova rad etiladi: har yangilanishdan oldin tekshiring.

## 3. Hamkor: fon servisi e'loni

Tayyor manifestda bitta servis bor: `RingService`, turi `shortService`. U faqat dala sinovidan oddiy yo'l bilan o'tmagan telefon modellarida
ishlaydi. Google sahifasi `shortService` ni alohida tilga olmaydi, lekin ishlatilgan **har** tur e'lon qilinadi deydi. Shuning uchun
**App content → Foreground service permissions** da:

| Savol | Matn |
|---|---|
| Vazifasi | *"When a restaurant receives a new order, the app plays an order alarm so that staff accept it in time. Each ring lasts up to 40 seconds and is repeated only while nobody has answered. It starts only from a high-priority push about a new order. A notification is shown the whole time; tapping or dismissing it stops the sound, and the alarm ends when the order is answered on any device."* |
| Kechiktirilsa yoki to'xtatilsa | *"The alarm is not heard. The customer's order waits without an answer and is cancelled or delivered late. The alarm cannot be deferred: it is only useful in the first seconds."* |
| Holat (use case) | Ro'yxatda mos band bo'lmasa: *Other*, *"Short alarm for a new order (shortService)"* |

Konsolda `shortService` uchun joy bo'lmasa, shu matn tekshiruvchiga izohga yoziladi. Dala sinovi bu servis kerak emasligini ko'rsatsa, u ilovadan
olib tashlanadi va e'lon kerak bo'lmaydi.

**Video** (30–60 soniya, sinov do'koni): 1) ilova ochiq, buyurtmalar ro'yxati; 2) ekran qulflanadi; 3) boshqa telefondan buyurtma beriladi;
4) signal chaladi, bildirishnoma ko'rinadi; 5) bosiladi, «Qabul qilish»; 6) signal to'xtaydi. Video servis ishlaydigan telefonda olinadi (sinov ilovasida
«V2 (xizmat)» yoqilgan). YouTube'ga «havola orqali» (unlisted) qo'yiladi.

## 4. Kuryer: fon servisi e'loni

Servis: `LocationService`, turi `location`, ruxsati `FOREGROUND_SERVICE_LOCATION`. Smena ochiq paytda ishlaydi.

| Savol | Matn |
|---|---|
| Vazifasi | *"A courier starts a shift in the app. While the shift is open, the app shares the courier's location with the store, and with the customer while their order is on the way, so that both can see where the order is. A permanent notification is shown. It stops when the courier ends the shift or signs out."* |
| Kechiktirilsa yoki to'xtatilsa | *"The store and the customer see an old place or none, the store cannot choose the nearest courier, and the customer does not know when to come out. The courier drives with the screen off or with a navigation app in front, so the updates must go on while the app is not visible."* |
| Holat (use case) | *Background Location Updates: user-initiated location sharing* |

**Video** (60–90 soniya): 1) ilova ochiladi, «Smenani boshlash»; 2) «Joylashuvingiz» tushuntirish ekrani to'liq ko'rinadi, «Roziman»; 3) telefonning ruxsat
oynasi; 4) smena ochildi, doimiy bildirishnoma ko'rinadi; 5) ekran o'chiriladi, xarita ilovasi ochiladi, bildirishnoma turibdi; 6) mijoz ekranida
kuryer nuqtasi; 7) smena yopiladi, bildirishnoma yo'qoladi. Ism, telefon va haqiqiy manzil ko'rinmasin.

Qoidaning sharti: servis odam boshlagan ish davomida ishlaydi va ish tugashi bilan to'xtaydi. 27.01.2027 dan Android 17 (API 37) ga mo'ljallangan
ilovadan aniq joylashuv uchun **yana bir** e'lon so'raladi. Bizda 36: hozir kerak emas, targetSdk 37 ga ko'tarilganda kerak bo'ladi.

## 5. Data safety: hamkor

Umumiy: ma'lumot yig'iladimi — **Yes**; uzatishda shifrlanadimi — **Yes**; o'chirishni so'rasa bo'ladimi — **Yes** (yuqoridagi havola).

| Google turi | Nima | Majburiymi | Maqsad |
|---|---|---|---|
| Name | Xodim ismi (do'kon yozgan) | ha | App functionality, Account management |
| Phone number | Kirish raqami; ega qo'shsa, SMS boradigan boshqa raqam | ha | App functionality, Account management, Security |
| User IDs | Hisob raqami | ha | Account management |
| Other actions | Qaysi buyurtmaga kim va qachon javob berdi, stop-list, «Pauza», ish vaqti | ha | App functionality |
| Photos | «Ombor»: nakladnoy yoki bozor ro'yxatining rasmi, odam o'zi olib yuborganda (30 kunda o'chadi; restoranda bo'lim yoqilmagan bo'lsa yuborilmaydi) | yo'q (Optional) | App functionality |
| Diagnostics | Signal keldimi, ko'rsatildimi, «Bezovta qilmang» yoqiqmi, telefon chala oladimi | ha | App functionality |
| Device or other IDs | O'rnatish raqami, push tokeni, telefon modeli bilan | ha | App functionality, Security |

**Yig'ilmaydi**: joylashuv, fayl, kontakt, SMS, karta ma'lumoti, nosozlik hisoboti, foydalanish statistikasi, reklama raqami. Ekranda mijozning ismi,
telefoni va manzili **ko'rinadi**, lekin u serverdan keladi, shu telefondan yig'ilmaydi.

## 6. Data safety: kuryer

Umumiy javoblar bir xil. Joylashuv qatorlari K3 to'lqinining kodidan.

| Google turi | Nima | Majburiymi | Maqsad |
|---|---|---|---|
| Precise location, Approximate location | Smena ochiq paytda (ekran o'chiq bo'lsa ham) joy, tezlik, yo'nalish; topshirish paytidagi joy | yo'q (do'kon talab qilsa, smena busiz ochilmaydi) | App functionality |
| Name | Ism (do'kon yozgan) | ha | App functionality, Account management |
| Phone number | Kirish raqami | ha | App functionality, Account management, Security |
| User IDs | Hisob raqami | ha | Account management |
| Other actions | Smena, buyurtma bosqichlari, topshirilgan pul yozuvi | ha | App functionality |
| Crash logs | Xato matni, ilova versiyasi | ha | App functionality |
| Diagnostics | Batareya foizi, servis holati | ha | App functionality |
| Device or other IDs | O'rnatish raqami, push tokeni | ha | App functionality, Security |

**Yig'ilmaydi**: rasm, fayl, kontakt, SMS, karta ma'lumoti, reklama raqami.

**"Shared" (uchinchi shaxsga berish), ikkala ilova.** Do'kon o'z xodimining ma'lumotini ko'radi, mijoz kuryerning ismi va yo'ldagi joyini ko'radi. Google
xizmat ko'rsatuvchiga berishni, odam o'zi boshlagan amalni va ilovadagi ochiq rozilik bilan berishni "sharing" demaydi. Kuryer joylashuvi shu istisnoga
kiradi deb **o'ylaymiz** (tushuntirish ekrani va «Roziman» bor). Yurist tasdiqlamasa, joylashuv qatorida *Shared* belgilanadi.

## 7. Shaxsiy hisobdan chiqarish

Qaror (29.12.2026): ilovalar egasining **bor** Play hisobidan chiqadi, kerak bo'lsa keyin kompaniyaga o'tkaziladi.

Avval qarang: Play Console → Settings → Developer account → **Account details**: hisob turi va ochilgan sanasi.

| Hisob | Nima o'zgaradi |
|---|---|
| Shaxsiy, 13.11.2023 **gacha** ochilgan | Majburiy yopiq sinov yo'q. Ichki sinovdan keyin production'ga chiqsa bo'ladi |
| Shaxsiy, 13.11.2023 **dan keyin** ochilgan | **Har ilova** uchun: yopiq sinov, kamida 12 sinovchi, 14 kun uzluksiz ro'yxatda. Keyin Dashboard → *Apply for production*, savollar, ko'rik odatda 7 kungacha |
| Tashkilot | Bu shart yo'q |

12 sinovchi bo'yicha: sinovchi havola orqali rozilik beradi va 14 kun **chiqib ketmaydi** (chiqib qaytsa, sanoq qaytadan). 15–20 kishi oling. Ichki sinov
(Internal testing, 100 kishigacha) bu 14 kunga **kirmaydi**. Hamkor va kuryer uchun sinovchilar bir xil odamlar bo'lishi mumkin.

Shaxsiy hisobda do'kon sahifasida hammaga ko'rinadi: egasining **yuridik ismi**, mamlakati va e-pochtasi. Ilovada pul ishlansa, to'liq manzil ham.

## 8. Keyin kompaniyaga o'tkazish

Ikki yo'l bor. Birinchisi osonroq: ilovalar joyidan qo'zg'almaydi.

**A. Shu hisobning turini o'zgartirish** (shaxsiy → tashkilot). Hisob to'liq tasdiqlangan bo'lsin, ogohlantirish qolmasin. Account details → *About you*: tashkilot
sayti tasdiqlanadi → *Change account type* → tashkilotning to'lov profili (D-U-N-S raqami kerak) → tasdiqlash. Ortga qaytarib bo'lmaydi; tugagach yangi
ilova yuborishdan oldin kamida 72 soat kutiladi. Hisobda boshqa shaxsiy ilovalar bo'lsa, ular ham kompaniyaniki bo'lib qoladi.

**B. Ilovani boshqa hisobga ko'chirish** (transfer). Kompaniyaning o'z hisobi ochiladi ($25, tasdiqlash).

1. Ikkala hisob faol va tasdiqlangan, ikkalasining ro'yxatdan o'tish to'lovi raqami (transaction ID) topilgan.
2. Eski hisob egasi Play Console'da ko'chirish so'rovini yuboradi, yangi hisob egasi qabul qiladi. Google odatda ikki ish kunida javob beradi.
3. **O'tadi**: foydalanuvchilar, yuklab olishlar soni, baho va sharhlar, sahifa matni, App content javoblari. Telefonlardagi ilova o'rnatilganicha qoladi.
4. **O'tmaydi**: sinov guruhlari (qayta tuziladi, sinovchilar qayta rozilik beradi), hisobot fayllari (oldin yuklab oling), Firebase va boshqa xizmatlar
   bog'lanishi (qayta ulanadi).
5. Ko'chirilgach: yangi hisobda upload key barmoq izini solishtiring, birinchi yangilanishni ichki sinovda tekshiring, signal kelishini sinang.

Ikkala yo'lda ham paket nomi va imzo kalitlari o'zgarmaydi, shuning uchun **yuklash kalitini yo'qotmang**.

**Play'dan tashqarida `.apk` tarqatish.** Google tasdiqlanmagan ishlab chiquvchining ilovasini cheklashni 30.09.2026 dan to'rt mamlakatda boshladi, 2027-yildan
dunyo bo'ylab. Play'dagi ilovalarning ko'pi o'zi ro'yxatga olinadi; bizning `.apk` boshqa kalit bilan imzolangani uchun uni Play Console'da **qo'lda** qo'shish
kerak bo'lishi mumkin.

## 9. Manbalar (29.12.2026 da o'qilgan)

| Mavzu | Manzil |
|---|---|
| Fon servisi va to'liq ekranli intent e'loni | https://support.google.com/googleplay/android-developer/answer/13392821 |
| Fon servisi turlari (`shortService`, `location`) | https://developer.android.com/develop/background-work/services/fgs/service-types |
| Data safety shakli | https://support.google.com/googleplay/android-developer/answer/10787469 |
| Foydalanuvchi ma'lumoti: siyosat havolasi, rozilik | https://support.google.com/googleplay/android-developer/answer/10144311 |
| Tushuntirish ekrani qanday bo'ladi | https://support.google.com/googleplay/android-developer/answer/11150561 |
| Joylashuv ruxsatlari | https://support.google.com/googleplay/android-developer/answer/9799150 |
| Aniq joylashuv e'loni (API 37, 27.01.2027) | https://support.google.com/googleplay/android-developer/answer/16558241 |
| Hisobni o'chirish | https://support.google.com/googleplay/android-developer/answer/13327111 |
| Tekshiruvchining kirishi | https://support.google.com/googleplay/android-developer/answer/15748846 |
| App content ro'yxati | https://support.google.com/googleplay/android-developer/answer/9859455 |
| Financial features | https://support.google.com/googleplay/android-developer/answer/13849271 |
| Shaxsiy hisob: 12 sinovchi, 14 kun | https://support.google.com/googleplay/android-developer/answer/14151465 |
| Ichki va yopiq sinov | https://support.google.com/googleplay/android-developer/answer/9845334 |
| Hisobda nima hammaga ko'rinadi | https://support.google.com/googleplay/android-developer/answer/13628312 |
| Hisob turini o'zgartirish | https://support.google.com/googleplay/android-developer/answer/16260648 |
| Ilovani ko'chirish | https://support.google.com/googleplay/android-developer/answer/6230247 |
| Imzo kalitlari | https://support.google.com/googleplay/android-developer/answer/9842756 |
| Target API | https://developer.android.com/google/play/requirements/target-sdk |
| Ishlab chiquvchini tasdiqlash | https://developer.android.com/developer-verification |
