# Kunlik hisobot: biznes egasi uchun qo'llanma

Har kuni belgilangan vaqtda Telegram'ga oldingi savdo kunining qisqa hisoboti keladi: tushum, cheklar soni, to'lov turlari,
eng ko'p sotilgan taomlar, filiallar. Buxgalter uchun esa shu raqamlardan Excel fayl yuklab olinadi. Hisobot kassaga ta'sir
qilmaydi: u ishlamay qolsa ham sotuv, smena yopish va chek chiqarish davom etadi.

Hisobot **Hamkor panelidagi** «Hisobotlar» bo'limida ([hamkor-panel.md](hamkor-panel.md)): «Kunlik», «Soatlik» va «Buxgalteriya» varaqlari.

## 1. Yoqish va o'chirish

«Hisobotlar» → «Kunlik» → **Kunlik hisobot Telegramga** kartasi. Standart holatda hisobot **hamma restoranda yoqiq**.
- O'chirish: «Kunlik hisobot yoqilgan» belgisini olib, **Saqlash**. Obunangiz qulflangan bo'lsa ham o'chirish ishlaydi.
- Qayta yoqish — belgini qo'yib, **Saqlash**.
- Obunasi qulflangan yoki faol bo'lmagan restoranga hisobot **kelmaydi** (karta "Yuborish to'xtatilgan" deb yozadi); kassa ishlayveradi.

Kartani faqat biznes egasi yoki butun restoran menejeri ko'radi va o'zgartiradi (`Sozlamalar` ruxsati). Bitta filialga biriktirilgan menejer
ko'rmaydi. Har o'zgarish jurnalga yoziladi.

## 2. Vaqt

**Yuborish vaqti** — restoran vaqti bilan, 20:00 dan 11:00 gacha, yarim soatlik qadam bilan. Standart — **23:30**.
- 23:30 yoki 22:00 kabi kechki vaqt — **bugungi** kun hisoboti.
- 00:00 dan keyingi vaqt (masalan 01:00 yoki 06:00) — **kechagi** kun hisoboti ("kun" yuborish lahzasidan 12 soat oldingi kunga qarab olinadi).

Karta "Keyingi yuborish" vaqtini ko'rsatadi. Bir kunga faqat bitta hisobot ketadi.

## 3. Qayerga boradi

«Qayerga yuboriladi»:
- **Biznes egalarining shaxsiy chati** (standart) — Telegram'da botga kirgan har bir biznes egasiga shaxsan. Xodimlar ko'rmaydi.
- **Restoran guruhi** — buyurtmalar keladigan guruh; unda xodimlar ham bor, ular ham raqamlarni ko'radi. Guruh ulanmagan bo'lsa hisobot
  biznes egalariga shaxsiy boradi.

Restoranda bir nechta filial bo'lsa, **Filiallar** ro'yxatidan hisobotga kiradiganlarni tanlang (hech biri tanlanmasa — hamma). Ko'p
filialda standart — bitta umumiy xabar (jami va har filial bir qatorda); «Filial bo'yicha alohida» yoqilsa — har filialga alohida xabar.

Hisobotda mijoz ismi va telefoni **bo'lmaydi**.

**Foyda xabarini ham yuborish.** Bu belgi standart holatda **o'chiq**; uni faqat tannarx va foydani ko'rish ruxsati bor
foydalanuvchi yoqa oladi. Yoqilsa, hisobotdan keyin kunning foydasi (taomlar tannarxi va chegirma ayirilgan), nega ko'paygani yoki kamaygani, tannarx ulushi alohida xabar bo'lib
**faqat shaxsiy chatga** boradi: biznes egalariga va «Lavozimlar va ruxsatlar» da tannarxni ko'rish ruxsati berilgan menejerlarga (filialga
biriktirilgan menejer faqat o'z filialining foydasini oladi). Hisobot guruhga yuborilsa ham, foyda xabari guruhga **hech qachon**
yuborilmaydi; kassir, ofitsiant va boshqa xodimlarga ham bormaydi. Menejerdan ruxsat olib qo'yilsa, xabar unga kelmay qoladi.
Ba'zi taomlarning tannarxi kiritilmagan bo'lsa, "Taxminiy foyda" deb yoziladi va u sotuvning necha foizi bo'yicha ekani aytiladi. 50 % dan kam bo'lsa foyda
raqami ko'rsatilmaydi. Retsept kiritilmagan restoranga va
sotuvsiz kunga bu xabar kelmaydi. Retsept va narxlar haqida: [tannarx.md](tannarx.md).

## 3a. Kechagi kun: nega ko'p yoki kam

Kecha necha pul foyda qoldi va nega o'zgardi, bitta sahifada: Hamkor panelida **Bosh sahifa** → **Kechagi kun** kartasi;
Hamkor ilovasida **Bugun** bo'limining tepasida.
Kecha o'tgan haftaning shu kuniga solishtiriladi (chorshanba chorshanbaga). O'sha kuni (hamma filialda) bayram bo'lgan, sotuv bo'lmagan yoki odatdagidan juda kam
bo'lgan bo'lsa, undan oldingi shu hafta kuni olinadi (ko'pi bilan to'rt hafta orqaga) va sahifada sanasi yoziladi.

- **Sabablar so'mda.** Ko'pi bilan to'rtta eng katta sabab: filialda sotuv bo'lmadi, taom erta tugadi, bitta taom ko'p yoki kam sotildi,
  buyurtma ko'paydi yoki kamaydi, o'rtacha chek o'zgardi, qo'shimchalar, chegirma, menyu narxi, masalliq narxi. Qolgani "Boshqa sabablar" qatorida. Qatorlar yig'indisi farqning o'ziga teng.
- **"Erta tugadi"** faqat taom stop-listga qo'yilgan yoki qozoni tugagan bo'lsa, kun oxirigacha qaytmagan bo'lsa va filial undan keyin yana kamida
  bir soat sotgan bo'lsa chiqadi. Shuning uchun taom tugaganda stop-listga qo'yishni odat qiling. Stop-listga boshqa sabab yozilgan bo'lsa
  (masalan, "Oshpaz kelmadi"), "sotuvdan olindi" deb chiqadi.
- **Tannarxi kiritilmagan taomlar bo'lsa**, "Taxminiy foyda" chiqadi va ostida u sotuvning necha foizi bo'yicha ekani yoziladi. Retsepti yangi kiritilgan
  yoki o'zgartirilgan taom farqni buzmaydi: u solishtirilmaydi.
- **"Zarar keltiradigan Steyk ko'p sotildi"** — bu taom narxidan qimmatga tushyapti: ko'proq sotilsa zarar ko'payadi, kamroq sotilsa kamayadi. Narxini yoki retseptini ko'rib chiqing.
- **"Qaytarilgan pul ayirilmagan"** — shu kuni mijozlarga pul qaytarilgan, u foydadan ayirilmagan.
- **"Go'sht qimmatlashdi"** faqat ombor yozuvlari buni ko'rsatsa chiqadi. Bo'lmasa "Taomlar tannarxi oshdi" deb yoziladi.
- **Foyda o'rnida taomlar tushumi** chiqsa: sizda tannarxni ko'rish ruxsati yo'q, ikki kundan birida sotuvlarning yarmidan ko'pi retseptsiz yoki
  retseptsiz (retsepti o'zgargan) taomlarning tushumi ko'p o'zgargan.
- **Kun tugamagan bo'lsa** (smena yopilmagan) raqam ko'rsatilmaydi. Smenani yoping.
- Telegram: foyda xabari yoqilgan bo'lsa sabablar shu xabarda keladi. Yoqilmagan bo'lsa kunlik hisobotning o'zida, tushum bo'yicha.

## 4. Sinov yuborish va qayta yuborish

- **Sinov yuborish** — oxirgi savdo kuni hisobotini hozir yuboradi (sozlamalarni tekshirish uchun). Bu oddiy hisobotni
  almashtirmaydi va ikkinchi marta "yuborilgan" deb yozilmaydi.
- **Qayta yuborish (sana)** — oxirgi 7 kundan istalgan kunni qayta yuboradi. Hisobot kelmay qolgan bo'lsa (karta "Oxirgi yuborish: ... — noma'lum"
  yoki "xato" desa) shuni ishlating. "Noma'lum" — hisobot yetib borgan bo'lishi mumkin, shuning uchun Rizqim uni o'zi qayta yubormaydi.
- Karta "Yuboradigan chat yo'q" desa: botga biznes egalaridan kamida bittasi kirishi yoki restoran guruhi ulanishi kerak.
- "Telegram guruhi uzilgan" — bot guruhdan chiqarilgan yoki guruh o'chirilgan: guruhni qayta ulang.
- Restoran faol emas yoki obuna qulflangan bo'lsa sinov ham yuborilmaydi.

## 5. Raqamlarni qanday o'qish

- **Tushum** — shu kuni yopilgan schyotlarning summasi, hamma to'lov turi bilan (qaytarishdan oldin): naqd, karta, QR, **nasiya**,
  zakladdan va sertifikatdan yopilgani ham. Demak bu "bugun kassaga tushgan pul" emas: nasiyaga sotilgan taom tushumda bor, lekin
  puli hali kelmagan. Eski qarz qaytarilsa yoki bron zakladi olinsa, pul keladi, lekin tushumga **qo'shilmaydi**. U kunning **smenalar** hisobotlari (Z) yig'indisiga tiyingacha teng; yopilgan smena — Z, ochiq smena — X.
  Smena hali ochiq bo'lsa hisobotda "Smena hali ochiq — raqamlar yakuniy emas" turadi.
- **Qaytarish** va **chegirma** alohida qatorda; chegirmada "internetsiz" qismi ko'rsatiladi. O'chirilgan taomlar tushumga va "Eng ko'p sotilgan" ga kirmaydi.
  Ikki kunga bo'lib to'langan buyurtma taomlari har kunda faqat o'sha kuni to'langan ulushida turadi; puli qaytarilib yana to'langani birinchi to'langan kunida qoladi.
- **Qarz qaytarildi** — mijozlar bugun qaytargan eski qarzlar (soni, summasi, shundan naqdi). **Bron zakladlari** — bugun olingan va
  qaytarilgan zakladlar. Ikkalasi ham olingan pul, lekin tushum emas.
- **Naqd pul hisobi** — kassadagi naqdni qog'ozda qo'shib tekshirish uchun: **Smena boshida** + **Kirdi** qatorlari − **Chiqdi** qatorlari =
  **Kassada bo'lishi kerak**. Nol qatorlar yozilmaydi.
  - Bitta kassada kunda bir necha smena bo'lsa, qo'ldan-qo'lga o'tgan pul **bir marta** sanaladi: boshida — kunning birinchi smenasi
    ochilgan summa, oxirida — oxirgi smenada bo'lishi kerak bo'lgan pul. Bir necha kassa bo'lsa, ular qo'shiladi ("2 kassa jami").
  - **Smenalar orasida olindi / qo'yildi** — bir smena yopilib, keyingisi ochilguncha kassadagi pul o'zgargan.
    **Sanoqda kam / ortiqcha chiqdi** — yopishda sanalgan naqd kutilganidan farq qilgan. Kunning oxirgi smenasidagi sanoq farqi bu
    yerda yo'q, u o'sha smenaning Z xabarida.
  - **Kassadan chiqim** — haqiqiy xarajat: bozorlik, ish haqi, kommunal va boshqalar.
  - **Restoran egasiga berildi, xarajat emas** va **Inkassatsiya, xarajat emas** — kassadan olingan, lekin sarflanmagan pul. Kuryerlarga
    qaytarilgan pul ham xarajat emas.
  - **Smena boshidagi farq** — smena oldingi yopishda sanalganidan boshqa summa bilan ochilgan: qancha va kassir aytgan sababi. Farq
    bo'lmasa, bu qator yo'q.
  - Smena yopilganda biznes egasiga boradigan Z xabarida ham xuddi shu hisob bor, oxirida sanalgan naqd va farq.
- **Onlayn (RIZQIM)** — kassadan o'tmagan yetkazilgan buyurtmalar; «Jami (kassa + onlayn)» ikkalasining yig'indisi. Puli **kassada olingan**
  onlayn olib ketish buyurtmasi **Tushum** da turadi, bu yerda ikkinchi marta sanalmaydi. Smena xabarida u "Onlayn buyurtma puli" qatorida.
  Naqd olib ketish buyurtmasi **mijozga berilgan kun**ga yoziladi (kecha bugunga buyurtma qilingan bo'lsa, bugunga); boshqalari buyurtma berilgan kunga.
- **Smenaga tushmagan to'lovlar** — kassada olingan, lekin hech bir smenaga yozilmagan to'lov: tushumga kirmaydi, menejer tekshirsin.
- **Tuzatish xabari.** Internetsiz olingan savdolar hisobotdan keyin kelishi mumkin. Keyingi kun ertalab Rizqim yana tekshiradi va farq bo'lsa
  **bitta** "Tuzatish: ... hisoboti yuborilgandan keyin N ta chek qo'shildi" xabarini yuboradi.
- «Kunlik» varaqdagi raqamlar buyurtma sanasi bo'yicha eski «Sotuv» varag'idan farq qilishi mumkin: «Kunlik» smenalarga, «Sotuv» buyurtma kuniga asoslanadi.

## 6. Buxgalter uchun Excel

«Hisobotlar» → «Buxgalteriya»: davrni tanlang (**ko'pi bilan 93 kun**), **Excel yuklab olish**. Soatiga ko'p so'ralsa "Juda ko'p so'rov"
chiqadi: bir necha soniya kuting. Fayl nomi: `rizqim_buxgalteriya_<dan>_<gacha>.xlsx`.

Varaqlar:
- **Kunlar** — har kun va filial bo'yicha: tushum, qaytarish, chegirma, onlayn. Filialsiz onlayn buyurtmalar "Filialsiz" qatorida.
- **Sotuv** — taomlar (MXIK kodi bilan), soni va summasi; pastida jami bloki: chek jami, chegirma va boshqalar.
- **Chiqimlar** — kassadan naqd chiqqan hamma pul (xarid, boshqa chiqim, ish haqi); restoran egasiga berilgani va inkassatsiya ham shu yerda, o'z nomi bilan (ular xarajat emas).
- **Qozondan qancha chiqqani**, **Hisobdan chiqarish** — faqat qozon bo'yicha sotadigan filiallar uchun.
- **Ma'lumot** — restoran, davr va cheklovlar ro'yxati.

**Cheklovlar** (faylning «Ma'lumot» varag'ida ham yozilgan):
- MXIK kodi, qadoq kodi va QQS stavkasi — **buyurtma vaqtidagi** qiymat: keyin taom kodini o'zgartirsangiz, oldingi sotuvlar eski kod bilan qoladi (davr ichida kod o'zgargan taom ikki qatorda chiqadi). Chekdagi kod esa to'lov paytida olinadi, oraliqda o'zgartirilgan bo'lsa farq qilishi mumkin. Kodsiz sotilgan taom kodsiz ko'rsatiladi (keyin kod qo'shsangiz ham). Bu imkoniyat qo'shilishidan oldingi sotuvlarda — taomning bugungi kodi.
- Chegirma schyot darajasida: taom qatoriga taqsimlanmagan, shuning uchun jami blokida alohida qator.
- Chiqimlarda faqat kassadan naqd chiqqanlari bor: kartadan yoki o'tkazma bilan xarid Rizqimda yo'q.
- Onlayn tushum «Tushum» ustuniga kirmaydi (alohida ustun).
- Ustunlar hozircha umumiy: buxgalter o'z namunasini bersa (1C ga nima kerakligi), moslashtiriladi.

Matn katakchalari formula sifatida ochilmaydi (`=` bilan boshlangan nom oddiy matn bo'lib qoladi).
