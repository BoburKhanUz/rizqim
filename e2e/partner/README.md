# e2e/partner

Hamkor ilovasi signalining oxirigacha sinovi: buyurtma chekautidan javobgacha, **haqiqiy** Laravel (Postgres), Reverb va
navbat ishchilari bilan. Ilova o'rnida uning o'z ma'lumot qatlami (`partner/mobile/packages/partner_data`) turadi. Google
(kirish va FCM) va SMS shlyuzi o'rnida `bin/outside.dart`: nima berilganini yozib oladi. Tashqariga so'rov **chiqmaydi**:
stekning proksisi boshi berk ko'cha, bitta urinish ham sinovni yiqitadi.

## Ishga tushirish

```bash
scripts/partner-e2e.sh                                 # stekni ko'taradi, sinovni yurgizadi, tozalaydi
scripts/partner-e2e.sh -- test/till_first_test.dart    # `--` dan keyingisi `dart test` ga beriladi
```

Kerak: PHP 8.3 (`pdo_pgsql`), `backend/` da `composer install`, ildizda `flutter pub get`, `curl`, `psql` va Postgres. Baza
nomida `e2e` yoki `testing` bo'lishi shart: har safar tozalanadi (`PARTNER_E2E_DB_*`). `dart test` ni to'g'ridan-to'g'ri
yurgizmang: manzillarni skript beradi. Yiqilsa skript loglar turgan papkani saqlab, yo'lini yozadi.

## Nima tekshiriladi

| Fayl | Senariy |
|---|---|
| `two_managers_test.dart` | naqd buyurtma ikki menejerda chaladi, birinchi qabul hammasini jim qiladi; ikkisi bir vaqtda bossa bittasi qabul qiladi |
| `till_first_test.dart` | kassasi ishlab turgan filial: birinchi 15 soniya kassaniki; kassa qabul qilsa telefonga push ham bormaydi |
| `paid_online_test.dart` | onlayn to'langan: «Ko'rdim» (ilovada yoki kassada); hech kim ko'rmasa 5 daqiqada boshqaruv markazida |
| `nobody_answers_test.dart` | javob yo'q: ega 90 soniyada, Telegram guruhi, SMS 3 daqiqada, 10 daqiqada tugaydi |
| `other_places_test.dart` | kassa, Mini App, Telegram va mijozning bekor qilishi: telefonlar baribir jim, qayerdan ekani ma'lum |
| `stores_apart_test.dart` | bir do'kon yoki filial signali boshqasiga ko'rinmaydi va chalmaydi |
| `who_sounds_test.dart` | `GET /staff/alerts` dagi `ring` push borgan telefonlar bilan bir xil; yagona eshituvchi hech qachon jim emas |
| `courier_pays_first_test.dart` | kuryer limiti tugagan: ilovada buyurtma yo'lga chiqmaydi va qancha to'lash kerakligi aytiladi (`cash_limit`); kassa pulni olgach chiqadi, yetkazilgach hisob nol |
| `pause_test.dart` | «Pauza»: ilovadan pauza → Mini App do'konni kartada, menyuda va checkout'da yopiq ko'rsatadi, eski buyurtma davom etadi → vaqti kelgach `scheduler` buyrug'i ochadi, yoki qo'lda, yoki holat o'zgarsa; ikki filialdan biri pauzada bo'lsa do'kon ochiq |
| `sms_settings_test.dart` | javobsiz buyurtma SMS'i egaga va kod bilan tasdiqlangan qo'shimcha raqamga; o'chirilsa hech kimga |
| `today_test.dart` | «Bugun» senariydagi buyurtmalar va panelning sotuv hisoboti bilan bir xil; «Kechagi kun» ham panelniki bilan |
| `stock_photo_test.dart` | «Ombor»: rasm `photos` navbatida o'qiladi, tekshirish paytida kelgan buyurtma baribir chaladi, ikki kishi bir vaqtda «Omborga kirim» bossa ham bitta kirim |
| `real_time_test.dart` | vaqt surilmaydi: takror 30 soniyada, sinov signali 15 soniyada |

Fayllar **parallel** yuradi: har senariy o'z do'koni, odamlari va telefonlarini yaratadi (`server/stage.php`). Vaqt kutilmaydi:
holat kutiladi (`until`), daqiqalar esa shu do'kon signalining vaqtlarini orqaga surish bilan o'tadi. Haqiqiy soat faqat
`real_time_test.dart` da.
