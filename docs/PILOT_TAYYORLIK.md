# Pilotga tayyorlik ro'yxati

Sana: 20.12.2026. Pilot — 1–3 ta haqiqiy do'kon haqiqiy tushum bilan. Asos: [LAUNCH_PLAN.md](LAUNCH_PLAN.md).

## 1. Tayyor

- **Kod.** Pilot uchun kerakli hamma to'lqinlar tugagan: M1, M2, M3, M4, M5, P (serversiz qismi), qoldiq tuzatishi (PR #70), Q1 (PR #71), H (PR #72).
- **Server, domenlar, DNS.** Ishchi server bor. Deploy GitHub Actions orqali qo'lda va tasdiq bilan ishlaydi.
- **Oxirgi deploy: 20.12.2026** (PR #72 gacha, a16c2b53): 16 xizmat ishlayapti, migratsiyalar bajarildi, `queue-reports` va scheduler ishga tushgan.
- **Qo'llanmalar.** Kassa, ofitsiant, oshxona ekrani, ega sozlamalari, uskunalar, internet uzilsa, kunlik hisobot: [guides/](guides/README.md). Qurilmalarni sinash: [HARDWARE_TEST.md](HARDWARE_TEST.md).
- **To'lovlar.** Click, Payme va Paylov haqiqiy kalitlarga tayyor: [PAYMENTS_GO_LIVE.md](PAYMENTS_GO_LIVE.md).
- **Huquqiy matnlar.** Landingda maxfiylik siyosati va foydalanish shartlari bor (PR #48).

## 2. Pilotdan oldin qilinadigan qadamlar

| # | Qadam | Kim | Holat |
|---|---|---|---|
| 1 | **Yangi deploy.** Serverga PR #66–#72 chiqadi: SMS sinovi, qoldiq tuzatishi, sharhlar va qaytarish shartlari, kunlik hisobot. Deploy migratsiyalarni ham bajaradi. Sharhlar migratsiyasi jadvallarni bir necha soniya band qiladi: hozir haqiqiy do'kon yo'qligi uchun istalgan vaqt mos, keyinchalik odam kam paytda. | Ega tasdiqlaydi, biz kuzatamiz | **Bajarildi** (20.12.2026) |
| 2 | **Deploydan keyingi tekshiruv.** `queue-reports` ishchisi va scheduler ishlayaptimi (OPERATIONS 33), boshqaruv markazida ogohlantirishlar toza. | Biz (server loglari egadan) | Deploydan keyin |
| 3 | **Kunlik hisobotni haqiqiy botda sinash.** Ega Telegram'ni bog'laydi, panelda "Kunlik" → "Sinov yuborish". | Ega | Deploydan keyin |
| 4 | **Pilot do'kon(lar)ni tanlash.** Format, manzil, ega bilan kelishuv. Suhbat savollari: [INVENTORY_ANALYSIS.md](INVENTORY_ANALYSIS.md) 8-bo'lim. | Ega | ? |
| 5 | **Qurilmalar.** Planshet yoki Sunmi, printer, kerak bo'lsa tarozi va oshxona ekrani. Haqiqiy qurilmada birinchi sinov ([HARDWARE_TEST.md](HARDWARE_TEST.md)). | Ega sotib oladi, biz sinovni boshqaramiz | ? |
| 6 | **Do'konni ulash.** Ega hisobi, menyu, xodimlar va PIN'lar, filial, printerlar. | Biz va do'kon | Do'kon tanlangach |
| 7 | **Onlayn to'lov kalitlari.** Click, Payme, Paylov haqiqiy merchant kalitlari serverga kiritiladi. | Ega (shartnoma), biz (sozlash) | ? |
| 8 | **Alohida bank hisobvarag'i** (O'RQ-1173, 23-modda). Marketda onlayn to'lov olish uchun shart. | Ega | ? |
| 9 | **Yurist.** Oferta, do'kon bilan shartnoma, qaytarish shartlarining namuna matni, 8 ta savol ([legal/ONLINE_SAVDO_QONUNI_1173.md](legal/ONLINE_SAVDO_QONUNI_1173.md)). | Ega | ? |
| 10 | **Fiskal yo'l.** Soliq qo'mitasi va OFD xatlari (LAUNCH_PLAN, P rejasi). Javob kelguncha kassa haqiqiy tushumda faqat sinov va parallel ishlaydi. Market pilotida chekni Click, Payme yoki Paylov chiqaradi. | Ega jo'natadi | ? |
| 11 | **Buxgalter namunasi.** Pilot buxgalteri hozir qo'lda nima teradi, 1C ga nima kerak. Excel eksporti shunga moslanadi. | Ega | ? |
| 12 | **Ishchi serverda bir kunlik sinov.** Har pilot formati uchun sinov do'konida bir ish kunini boshidan oxirigacha bosib chiqish ([4-bo'lim](#4-ishchi-serverda-bir-kunlik-sinov)). | Ega (biz yonida) | Deploydan keyin, do'kon ulanishidan oldin |

"?" — holati bizga noma'lum; ega aytgach yangilanadi.

## 3. Ikki yo'l

- **Market pilot (tezroq).** Telegram Mini App va onlayn to'lov. Kerak: 1, 2, 4, 6, 7, 8, 9.
- **POS pilot.** Kassa do'konda. Kerak: 1–6. Haqiqiy tushum fiskal yo'l (10) hal bo'lgach. Unga qadar parallel ishlatish: do'kon eski kassasi bilan birga ishlaydi, raqamlar solishtiriladi.

## 4. Ishchi serverda bir kunlik sinov

Haqiqiy do'kon ulanishidan oldin ega **ishchi serverda, sinov do'konida** bir ish kunini o'zi bosib chiqadi. Maqsad: smena
ochilishidan Z hisobotgacha hamma narsa ishlashini va raqamlar bir-biriga to'g'ri kelishini o'z ko'zi bilan ko'rish.
Dasturchi bo'lish shart emas: har qadamda nima bosish va nimani ko'rish kerakligi yozilgan.

Xuddi shu kunlar bizning avtomatik sinovimizda ham har safar o'tadi (14 ta formatning hammasi, `e2e/pos`), lekin u sinov
serverida. Bu ro'yxat esa ishchi server, haqiqiy planshet va haqiqiy printerni tekshiradi.

**Boshlashdan oldin:**

- **Sinov restorani** kerak: haqiqiy mijoz ko'rmaydigan do'kon (yo'q bo'lsa, bizdan so'rang, ochib beramiz). Haqiqiy
  do'konda sinamang: sinov sotuvlari hisobotga tushadi.
- Fiskal **sinov rejimida** bo'lsin ([ega-pos-sozlash.md](guides/ega-pos-sozlash.md#3-fiskal-sozlamalar)): cheklar soliqqa ketmaydi.
- Menyuda 5–6 ta taom narxi bilan, kamida bitta menejer va bitta kassir PIN bilan, kassa plansheti ulangan bo'lsin
  ([ega-pos-sozlash.md](guides/ega-pos-sozlash.md#1-boshlash-tartibi), 0–11-qadamlar).
- Har formatni alohida kuni yoki alohida filialda sinang. Format **Kassa sozlamalari** → **Format** da tanlanadi; ochiq
  buyurtma va smena bo'lmagan paytda almashtiring.
- Qog'ozga yozib boring: har to'lov summasi va turi (naqd, karta, QR). Oxirida Z bilan solishtirasiz.
- Biror qadamda yozilgani chiqmasa: ekranni suratga oling, qadam raqamini yozing va bizga yuboring. Davom etavering.

### 4.1. Choyxona (xona, bosqichlar, xona puli)

Qo'llanmalar: [kassa.md](guides/kassa.md), [ofitsiant.md](guides/ofitsiant.md), [oshxona-ekrani.md](guides/oshxona-ekrani.md).

| # | Nima qilasiz | Nimani ko'rasiz |
|---|---|---|
| 1 | Panelda **Kassa sozlamalari** → **Format** → **Choyxona**. | Modullar ro'yxatida xonalar, xona puli, choy-non, bron, xizmat haqi yoqilgan. |
| 2 | Kassada PIN bilan kiring → **Smena** → boshlang'ich naqdni yozing (masalan, 300 000) → **Smenani ochish**. | "Smena ochildi." Birinchi ekran — zal xaritasi. |
| 3 | Bo'sh xonani bosing → mehmonlar soni 4 → ofitsiantni tanlang → **Ochish**. | Xona band rangda. Buyurtmaga xona puli (va choy-non qoidasi bo'lsa choy, non) o'zi qo'shilgan. |
| 4 | Choy va salat qo'shing → **Yuborish**. | "Oshxonaga yuborildi". Sex printeridan marka chiqadi yoki oshxona ekranida chipta paydo bo'ladi. |
| 5 | Oshxona ekranida taomlarni **tayyor** qiling. Kassada (yoki ofitsiant telefonida) **Berildi**. | Qator belgisi "tayyor", keyin "berildi" bo'ladi. |
| 6 | Ikkinchi bosqich: osh (kg bilan) va shashlik qo'shing → **Yuborish**. | Yangi bosqich alohida ko'rinadi, kg'li osh narxi og'irlikka qarab hisoblangan. |
| 7 | Yuborilgan bitta taomni o'chiring: qator → **O'chirish** → sabab → menejer PIN'i. | Oshxonada **O'CHIRILDI** belgisi. Taom jamidan chiqdi. |
| 8 | **Schyot tuzish** → **Schyotni chiqarish**. | Qog'ozda restoran nomi, "Hisob #...", taomlar, xona puli, xizmat haqi va jami. |
| 9 | **To'lash** → bir qismini **Naqd**, qolganini **Karta** (karta turi va terminal chekidagi raqam). | Fiskal chek chiqadi (sinov rejimi). Xona bo'shaydi. |
| 10 | Yana bitta xonani oching, 2–3 taom, **QR** yoki naqd bilan to'lang. | Ikkinchi chek. |
| 11 | **Navbat** → **Bugun yopilgan** → birinchi buyurtma → **Pulni qaytarish** → naqd to'lovdan 20 000 → sabab → menejer PIN'i. | Qaytarish cheki chiqadi. |
| 12 | **Smena** → **X hisobot**. | Cheklar soni 2. Naqd, karta, QR summalari yozganlaringizga teng. Qaytarilgan 20 000. **Kassada bo'lishi kerak** = boshlang'ich naqd + naqd sotuv − 20 000. |
| 13 | **Smenani yopish (Z)** → kassadagi pulni kupyuralar bo'yicha kiriting → **Smenani yopish (Z)**. | **Farq yo'q**. Z hisobot chop etildi. |
| 14 | Panelda **Hisobotlar** → **Kunlik** → **Sinov yuborish**. | Telegram'ga kunlik hisobot keladi. **Tushum** — ikkala chek jami (qaytarishdan oldin), Z dagi raqamga teng; **Qaytarish** alohida qatorda. |

### 4.2. Restoran (stol, ofitsiant, oshxona ekrani)

Qo'llanmalar: [restoran.md](guides/restoran.md), [ofitsiant.md](guides/ofitsiant.md), [kassa.md](guides/kassa.md).

| # | Nima qilasiz | Nimani ko'rasiz |
|---|---|---|
| 1 | **Format** → **Restoran**. **Sozlamalar** → **Xizmat haqi** da foiz turibdi (masalan, 10%). | Kassa zal xaritasidan boshlanadi. |
| 2 | Kassada smenani oching (boshlang'ich naqd bilan). | "Smena ochildi." |
| 3 | Ofitsiant telefonida PIN bilan kiring → stolni oching (4 mehmon) → 1-kursga salat, 2-kursga asosiy taom qo'shing → **Yuborish**. | Oshxona ekranida faqat 1-kurs chiqadi. Stol kassadagi xaritada band. |
| 4 | Oshxona ekranida 1-kursni tayyor qiling. Ofitsiant: **Berildi**, keyin **2-kursni yuborish**. | 2-kurs oshxona ekranida paydo bo'ladi. Ofitsiantga "tayyor" xabari keladi. |
| 5 | Yuborilgan bitta taomni o'chiring (menejer PIN'i). | Oshxonada **O'CHIRILDI**. Jami kamaydi. |
| 6 | Ofitsiant: **Boshqa ofitsiantga berish** → ikkinchi ofitsiant (menejer PIN'i so'ralishi mumkin). | Stol ikkinchi ofitsiantning ro'yxatiga o'tdi. |
| 7 | Ofitsiant: **Schyot so'rash**. Kassada stolni oching → **Schyot tuzish**. | Schyotda taomlar va xizmat haqi (masalan, 300 000 dan 30 000). |
| 8 | **To'lash** → **Karta** (turi va terminal raqami). | Fiskal chek. Stol bo'shaydi. |
| 9 | Ikkinchi stol: 2–3 taom, to'lov **Naqd**. Uchinchi stol: to'lov **QR**. | Har biriga alohida chek. |
| 10 | Naqd to'langan buyurtmadan pul qaytaring (**Pulni qaytarish**, menejer PIN'i). | Qaytarish cheki. |
| 11 | **X hisobot**. | Cheklar soni 3. To'lov turlari yozganlaringizga teng. **Ofitsiantlar** bo'limida har ofitsiant sotuvi. |
| 12 | **Smenani yopish (Z)**: naqdni sanang, bank terminali jamini yozing. | **Farq yo'q**. Karta bo'yicha ham "Farq yo'q". |

Kabobxona va baliqxonada qo'shimcha tekshiring ([restoran.md, 7-bo'lim](guides/restoran.md#7-six-ogirlik-va-mangal-vaqti-kabobxona-baliqxona)):
six taomda **×5**, **×10** tugmasi bir bosishda shuncha dona qo'shadi; baliqda **Og'irlikni kiritish** qilinmaguncha schyot
tuzilmaydi, kiritilgach narx haqiqiy kg bo'yicha chiqadi.

### 4.3. Fast food va tez kassa (avval to'lov, raqam)

Qo'llanmalar: [tez-kassa.md](guides/tez-kassa.md), [fast-food.md](guides/fast-food.md), [mijoz-ekrani.md](guides/mijoz-ekrani.md).

| # | Nima qilasiz | Nimani ko'rasiz |
|---|---|---|
| 1 | **Format** → **Fast food** (yoki **Qahvaxona**, **Kafe**). | Kassa **tez kassa**dan boshlanadi: chapda taom tugmalari, o'ngda savat. |
| 2 | Smenani oching. | "Smena ochildi." |
| 3 | Bitta taomni bosing → **To'lash** → **Naqd** → **To'lash**. | Chek va talon chiqadi, talonda yirik **raqam** (masalan, 1). Oshxona ekranida chipta "To'langan" belgisi bilan. |
| 4 | **×3** ni bosib, keyin taomni bosing; hajmi bor ichimlik qo'shing (hajmni tanlang) → **To'lash** → **Karta**. | Savatda 3 dona bir qatorda. Ichimlik narxi hajmga qarab. Ikkinchi raqam (2). |
| 5 | Kombo bo'lsa: kombo tugmasi → slotlarda tanlang → **Qo'shish** → **To'lash** → **QR**. | Chekda kombo bitta qator, tagida tarkibi narxsiz. |
| 6 | Oshxona ekranida birinchi buyurtmani tayyor qiling. | Kassa ovoz beradi: "1 raqam tayyor!". Tayyor raqamlar ekranida raqam **Tayyor** ustunida. |
| 7 | Kassada raqam yonidagi **Berildi**. | Raqam ro'yxatdan va taxtadan chiqadi. |
| 8 | Ekrani yo'q sexdagi taom (masalan, vitrinadagi shirinlik yoki choy) bor buyurtmada raqam o'zi tayyor bo'lmaydi: kassada **Tayyor** ni bosing. | Raqam **Tayyor** ga o'tadi. Bu xato emas: ekran yo'q sexda taomni hech kim "tayyor" demaydi. |
| 9 | Xato urilgan, hali to'lanmagan buyurtma: ⋮ → **Buyurtmani bekor qilish** → menejer PIN'i. | Buyurtma yo'qoladi, raqami taxtadan chiqadi. |
| 10 | To'langan buyurtmadan **Pulni qaytarish** (menejer PIN'i). | Qaytarish cheki. |
| 11 | **X hisobot**. | Cheklar soni va to'lov turlari yozganlaringizga teng. |
| 12 | **Smenani yopish (Z)**: naqdni sanang, **Bank terminali: kunlik jami** ni yozing. | **Farq yo'q**, karta bo'yicha ham. |

Raqami allaqachon **Tayyor** bo'lgan, lekin hali to'lanmagan buyurtmadan ham bitta taomni o'chirish mumkin (sabab va
menejer PIN'i bilan, boshqa yuborilgan taom kabi).

### 4.4. Osh markazi (qozon, "Tugadi", hisobdan chiqarish)

Qo'llanmalar: [tez-kassa.md](guides/tez-kassa.md#osh-markazi), [oshxona-ekrani.md](guides/oshxona-ekrani.md). Somsaxona va
tamaddixonada ham xuddi shu tartib: qozon o'rnida tandir partiyasi.

| # | Nima qilasiz | Nimani ko'rasiz |
|---|---|---|
| 1 | **Format** → **Osh markazi**. **Menyu**da osh **qozon bilan** sotiladigan qilingan. | Kassa tez kassadan boshlanadi. Osh tugmasi kulrang: **Tugadi** (qozon hali ochilmagan). |
| 2 | Oshxona ekranida (yoki panelda **Qozon**) **Yangi qozon** → osh → **10** porsiya → **Ochish**. Sinov uchun ataylab kam yozing. | Kassada osh tugmasi yoqildi. |
| 3 | Kassada smenani oching. | "Smena ochildi." |
| 4 | Osh → **To'lash** → **Naqd**. | Chek, talon, raqam. |
| 5 | **×5** → osh → **To'lash** → **Karta** (RRN bilan). | 5 porsiya bitta qatorda. Qozonda 4 porsiya qoldi. |
| 6 | 5 porsiya sotib ko'ring. | Kassa sotmaydi: qozonda 4 ta qolgan. 4 porsiya sotiladi. |
| 7 | Yana bitta osh bosing. | Tugma kulrang: **Tugadi**. Boshqa kassa va ofitsiant telefonida ham shunday. |
| 8 | **Yangi qozon** → 10 porsiya. Kassada 2 porsiya soting. | Osh yana sotuvda, sahifani yangilash shart emas. |
| 9 | Tayyor raqamlarni **Berildi** qiling. | Raqamlar ro'yxatdan chiqadi. |
| 10 | Kechqurun: **Smena** → **Hisobdan chiqarish** → qozon → **Hammasi** → **Sotilmay qoldi** → **Qozonni ham yopish** → menejer PIN'i. | "Osh · qoldi 8 porsiya" hisobdan chiqdi. |
| 11 | Bitta to'lovdan **Pulni qaytarish** (menejer PIN'i). | Qaytarish cheki. |
| 12 | **X hisobot**. | To'lovlar yozganlaringizga teng. **Hisobdan chiqarilgan taomlar** blokida 8 porsiya. |
| 13 | **Smenani yopish (Z)** (naqd va bank terminali jami). | **Farq yo'q**. |
| 14 | Panelda **Qozondan qancha chiqdi**. | Tayyorlangan 20 = sotilgan 12 + hisobdan chiqarilgan 8. Farq 0. |

### 4.5. Ombor va tannarx (bir kun)

Qo'llanmalar: [tannarx.md](guides/tannarx.md), [ombor.md](guides/ombor.md), [kunlik-hisobot.md](guides/kunlik-hisobot.md).
Buni 4.1 yoki 4.2 dagi kun bilan birga qiling: 1–4-qadamlar smenadan oldin, qolgani sotuvdan keyin.

| # | Nima qilasiz | Nimani ko'rasiz |
|---|---|---|
| 1 | **Tannarx** → **Masalliqlar** → **Masalliq qo'shish**: guruch (kg), go'sht (kg), sabzi (kg). | Uchta masalliq, yonida "narx kiritilmagan". |
| 2 | **Tannarx** → **Retseptlar** → osh: guruch 150 g, go'sht 100 g, sabzi 120 g (**Yo'qotish** 20%) → **Saqlash**. Bitta taomni ataylab retseptsiz qoldiring. | Sabzining **Brutto**si 150 g. |
| 3 | **Ombor** → **Kirim** → **Yangi kirim**: guruch 20 kg — 300 000, go'sht 10 kg — 950 000, sabzi 10 kg — 50 000 → **Saqlash**. | **Qoldiq**: 20, 10 va 10 kg. Retseptda oshning tannarxi 12 500 so'm (2 250 + 9 500 + 750). |
| 4 | **Qoldiq** → **Chegaralarni kiritish**: guruch 19,5 kg. Oshpazga **Rollar va huquqlar** da ombor **sanash** ruxsatini bering. | Hozircha **Kam qoldi** belgisi yo'q. |
| 5 | Kunni o'tkazing (4.1 yoki 4.2): 6 porsiya osh va retseptsiz taomdan 2–3 ta soting, to'lang. | Cheklar chiqadi. Kassada hech narsa o'zgarmagan: ombor kassani to'xtatmaydi. |
| 6 | 5–10 daqiqa kuting, **Ombor** → **Qoldiq**. | Guruch 19,1 kg (20 − 6 × 0,15), go'sht 9,4 kg, sabzi 9,1 kg. Guruchda **Kam qoldi**. |
| 7 | **Ombor** → **Hisobdan chiqarildi** → **Hisobdan chiqarish** → **Buzildi** → sabzi 0,5 kg. | Sabzi 8,6 kg. Chiqit hisobotida 2 500 so'm. |
| 8 | Oshpaz o'z telefonida: **Ombor** → **Sanoq** → **Yangi sanoq** → **Hamma masalliqlarni qo'shish** → go'shtga 9,2, qolganiga qoldiqdagi raqamni yozadi → **Yuborish**. | Oshpazga daftardagi qoldiq **ko'rsatilmaydi**. |
| 9 | Menejer (yoki ega) sanoqni ochadi. | **Sanaldi**, **Daftarda**, **Farq** ustunlari: go'sht −0,2 kg, qolganlari 0. |
| 10 | **Tasdiqlash**. Keyin farq hisobotini oching. | Go'sht qoldig'i 9,2 kg. Farq hisobotida go'sht: daftarda 9,4, sanaldi 9,2, farq −0,2 kg. (Birinchi sanoqda hisobot faqat shu uch raqamni ko'rsatadi; kirim, sarf, chiqit va kamomad so'mda — ikkinchi sanoqdan boshlab.) |
| 11 | **Ombor** → **Retseptsiz taomlar**. | Retseptsiz qoldirgan taomingiz, soni va tushumi bilan. |
| 12 | **Tannarx** → **Foyda hisoboti** (bugun). | Osh: 6 ta, tannarx 75 000. **Qamrov** 100% dan past: retseptsiz taom tushumi alohida turadi va foydaga qo'shilmagan. |
| 13 | **Hisobotlar** → **Kunlik** → **Foyda xabarini ham yuborish** ni yoqing → **Saqlash** → **Sinov yuborish**. | Telegram'ga uchta xabar: kunlik hisobot (tushum Z ga teng), **Foyda** (taxminiy foyda, food cost, qamrov), **Ombor** (kam qoldi: guruch; hisobdan chiqarishlar soni). |

Tekshirish qoidasi har masalliq uchun bitta: **qoldiq = kirim − retsept bo'yicha sarf − chiqit ± sanoq tuzatishi**.

Ikki narsani bilib qo'ying:

- Sotuv ombordan **darhol ayrilmaydi**, 5 daqiqagacha kechikadi. Yuborilgan, keyin to'lovdan oldin o'chirilgan (pishgan)
  taom masallig'i **Hisobdan chiqarildi** ga yana ham kechroq, o'chirilgandan kamida 2 daqiqa o'tgach tushadi.
- Sanoqni tasdiqlaganda tizim avval shu kechikkan sotuv va chiqitlarni o'zi yozadi, shuning uchun hech narsa ikki marta
  ayrilmaydi. Baribir sanoqni oshxona yopilgach boshlash qulay: sanayotganda javondagi narsa o'zgarmaydi.

### 4.6. Sinov tugagach

Hamma jadvalda "Nimani ko'rasiz" ustuni to'g'ri chiqqan bo'lsa, format pilotga tayyor. To'g'ri chiqmagan qadamlarni
(raqami, surati) bizga yuboring. Sinov do'konidagi sotuvlar haqiqiy do'koningiz hisobotiga tushmaydi.
