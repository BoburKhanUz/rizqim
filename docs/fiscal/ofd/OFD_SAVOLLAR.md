# OFDga savollar (marketpleys cheklari)

"Yangi texnologiyalar" markaziga xat bilan yoki shartnoma uchrashuvida beriladi. Har birida biz hozir qanday qilganimiz
yozilgan: javob boshqacha bo'lsa, shu joy o'zgaradi. Asos: `marketplace/technical-instruction-v6.5.docx`, 2.1-model.

1. Butun marketpleys uchun bitta VFM yetadimi yoki har restoranga alohida kerakmi? CSR dagi `UID` nima bo'lishi kerak?
   **Hozir:** butun platforma uchun bitta VFM.
2. Bir xil (VFM, `ReceiptSeq`) qayta yuborilsa nima qaytadi? Chek holatini so'rash usuli bormi? Raqamlarda uzilish
   (bo'sh raqam) mumkinmi? **Hozir:** o'sha chekni qayta yuborish xavfsiz deb olingan, holat so'rovi yo'q, uzilish mumkin.
3. 2.1-modelda kunlik hisobot (`DReportInfo`) majburiymi? Cheksiz kun uchun yuboriladimi? Kechikib qabul qilingan
   chekdan keyin qayta yuboriladimi? **Hozir:** har kuni yuboriladi, bo'sh kun o'tkazib yuboriladi, raqam o'zgarsa qayta.
4. Oldindan to'langan yetkazib berish buyurtmasi: to'lov paytida sotuv cheki to'g'rimi yoki avans, keyin yetkazilganda
   sotuv cheki kerakmi? **Hozir:** to'lov paytida sotuv cheki.
5. Bonus (keshbek) bilan to'langan buyurtma chekda qanday ko'rsatiladi (`ReceivedCard`, `Voucher`, `Other`)?
   **Hozir:** chek chiqarilmaydi (v1 dan tashqarida).
6. Yetkazib berishda naqd to'lov: chekni marketpleys chiqaradimi yoki restoran kassasi? **Hozir:** marketpleys chiqarmaydi.
7. `OwnerType` qiymatlari ro'yxati (hujjatda yo'q). **Hozir:** taom 1, xizmat 2.
8. `ExtraInfo`: xaridor telefoni majburiymi; Click/Payme/Paylov orqali to'lovda `CardType` va `PPTID` nima bo'ladi?
   **Hozir:** telefon bo'lsa yuboriladi (bo'lmasa `ExtraInfo` yo'q), `CardType` 2, `PPTID` = provayder tranzaksiya raqami.
9. Qator QQSi qaysi summadan va qanday yaxlitlanadi? Hujjat misollari chegirmadan oldingi `Price` dan pastga yaxlitlashni
   ko'rsatadi. **Hozir:** `floor(Price × stavka / (100 + stavka))`, chegirmadan oldingi narxdan.
10. Summa bo'yicha qisman qaytarish (taom tanlanmaydi): hamma qator chegirma bilan yuborilishi qabul qilinadimi?
    **Hozir:** ha, qaytarilgan summa qatorlarga mutanosib bo'linadi.
11. Ishchi (production) server manzili va ildiz sertifikati qanday? **Hozir:** sozlama, bo'sh.
12. Summa qoidasi aynan `|Σ(Price − Discount − Other) − (ReceivedCash + ReceivedCard)| ≤ 10000` tiyinmi (hujjatda formula
    rasm)? **Hozir:** shunday deb olingan; biz aniq teng summa yuboramiz.
13. `txkm` kirish (`auth/login`) so'rovidagi maydon nomlari va token javobi qanday? **Hozir:** `username`, `password` →
    `access_token`.
14. MXIK o'zgarishlar tarixi yo'li qaysi: `integration-mxik` yoki hujjatda yozilgan `integratiom-mxik`?
    **Hozir:** ikkalasi ham sinab ko'riladi.
15. `Name` string(63) — belgilar sonimi yoki UTF-8 baytlari (kirillcha 63 belgi = 126 bayt)? **Hozir:** belgilar.
16. Sotuvdan darhol keyingi qaytarishda kod 12 (yozuv topilmadi) kelishi mumkinmi, qancha vaqtdan keyin qayta yuborish
    kerak? **Hozir:** qaytarish chekida kod 12 qayta urinish deb olinadi.
17. Ishchi serverning tashqi IP manzilini ruxsat ro'yxatiga qanday tartibda qo'shasiz (ariza, muddat, test va ishchi
    server, `txkm` uchun ham)? **Hozir:** server O'zbekistonda, to'g'ridan-to'g'ri ulanadi.
18. Javobi kelmay qolgan chekni (VFM, ReceiptSeq) qayta yuborganda kod 100 (vaqt farqi) kelsa: OFD avvalgi yuborishni
    qabul qilgan-qilmaganini qanday bilamiz (tekshirish so'rovi bormi), va o'sha raqamni yangi `Time` bilan qayta
    imzolab yuborish xavfsizmi (OFD bir raqamni ikki marta ro'yxatga olmaydimi)? **Hozir:** bunday chek qo'lda hal
    qilishga qoldiriladi, yangi vaqt bilan yuborilmaydi (OPERATIONS 43.4).
