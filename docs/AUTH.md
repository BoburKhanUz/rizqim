# Kirish, rollar va qurilmalar

Bu hujjat Rizqim backend'iga kim va qanday kirishini, xodimlar nima qila olishini va qaysi harakatlar jurnalga
yozilishini tushuntiradi (P1-12). Barcha endpointlar `/api/v1` ostida.

## Qisqacha

| Kim | Qanday kiradi | Token |
|---|---|---|
| Telegram Mini App | `POST /auth/telegram` (initData) | Bitta token, `SANCTUM_TOKEN_EXPIRATION` (30 kun). 401 bo'lsa initData bilan qayta kiradi |
| Mobil ilova (mijoz, hamkor, kuryer) | `POST /auth/telegram` yoki `POST /auth/phone/verify`, `device` bilan | Qisqa access token (15 daqiqa) + refresh token (30 kun) |
| Hamkor paneli (`partner/web`) | `POST /auth/phone/verify`, `account = staff`, `device.type = web`; so'rovni brauzer emas, panelning Next serveri yuboradi | Access token faqat brauzer xotirasida; refresh token httpOnly cookie'da (Next route handler), `localStorage` yo'q. [partner/web/README.md](../partner/web/README.md) |
| POS/KDS terminal | `POST /devices/pair` (8 belgili kod, `ABCD-EFGH`) | Terminalning o'z tokeni (365 kun yoki o'chirilguncha) |
| Terminaldagi xodim | `POST /devices/{device}/staff-session` (PIN) | Qisqa xodim sessiyasi (12 soat), terminalga bog'langan |
| RIZQIM jamoasi (P4-11, Boshqaruv markazi) | `POST /admin/auth/login` (email + parol) → TOTP kod (2FA) | Alohida `admin` tokeni: 12 soat, 60 daqiqa harakatsizlikda tugaydi; faqat `/admin/*` da ishlaydi, boshqa tokenlar u yerda ishlamaydi. [API.md](API.md) "Admin API" |

| RIZQIM agenti (joylarni ulaydi; `AGENTS_ENABLED`) | `POST /agents/session` (agentlar botining initData'si) | Sanctum tokeni `agents-app`, 12 soat, faqat ilova xotirasida, yangilash tokeni yo'q. Faqat `/agents/*` va `POST /auth/logout` |

**Agent roli.** `users.role = agent`: faqat ism, telefonsiz, Telegram ID'siz, restoransiz (telefon va Telegram ID `agents` jadvalida).
Uning tokeni boshqa hech bir yo'lni ochmaydi (`App\Domain\Agents\AgentWall`), `TokenService` ham unga boshqa token bermaydi.
Birinchi kirish bir martalik taklif havolasi bilan (`t.me/<bot>?startapp=i_…`, bazada faqat xeshi). Bloklash hamma tokenlarini
darhol bekor qiladi. Batafsil: [AGENTS.md](AGENTS.md).

## 1. Telegram va SMS kod bilan kirish

**Telegram.** `POST /auth/telegram` `{initData, bot_username, start_param?}`. Javob o'zgarmagan:
`{token, user, store, sms_verification_required}`. Mini App hech narsa o'zgartirmaydi. Asosiy bot orqali mijoz do'konsiz
ham kiradi (`store: null`: faol do'kon yo'q yoki `store_<uuid>` faol emas/noma'lum); do'kon botlari faol do'konini talab
qiladi (404). Faol bo'lmagan do'kon xodimi Telegram orqali har qanday bot va havoladan 404 oladi (kirish qaytaradigan
hisob bo'yicha); SMS kod, refresh token va kassa bunga bog'liq emas (P4-22: kassa to'xtamaydi). Batafsil: [API.md](API.md) 2-bo'lim.

**Xodim taklifi boshqa hisobni hech qachon uzmaydi (audit S1).** Taklif havolasi (`invite_<token>`: Mini App
`start_param` yoki botda `/start invite_…`) avval shu Telegram hisobini boshqa do'kondagi hisobdan o'zi uzib qo'yardi:
begona havolaga bir marta bosgan ega o'z do'konidan chiqib qolardi. Endi:
- Telegram hisobi **boshqa do'konda** ega, menejer yoki boshqa xodim bo'lsa, taklif qabul qilinmaydi:
  `POST /auth/telegram` — 409, `data.reason = invite_account_in_another_store`; botda shu matnli xabar
  (`employee_link_refused`). Hech narsa o'zgarmaydi, taklif egasini kutib turadi. Avval o'sha do'kon egasi xodimni
  ro'yxatdan chiqaradi (`DELETE /owner/employees/{id}`), keyin havola ishlaydi. Bloklangan kuryerni faqat
  yopilmagan hisob ushlab tursa (K2), sabab o'sha, `data.cause = courier_has_cash` va summalar (`balance`, `held`) bilan. «Kuryer o'zi boshqa do'konga o'tadi»
  holati ataylab olib tashlandi: tasdiqlash tugmasi ham aldangan egani himoya qilmaydi.
  Faqat **amaldagi o'rin** rad etadi: do'kon ishlab turibdi (`stores.is_active`, o'chirilmagan — Telegram orqali kirish
  ham shu qoidaga qaraydi) va odam o'sha o'rinda bloklanmagan; qarzdor do'kon (`payment_required`, `finance_hold`)
  ishlab turgan hisoblanadi. O'chirilgan yoki to'xtatilgan do'kondagi o'rin, yoki odam bloklangan o'rin taklifga
  to'sqinlik qilmaydi (aks holda bunday odam hech qachon taklif qabul qila olmasdi) va taklif qo'llanganda, o'sha
  tranzaksiyada, **bo'shatiladi**: xodimni o'chirishdagi yo'l bilan (`User::retireFromStore`: mijoz roli; do'kon,
  filial, xodim kodi, PIN va sessiyalar yo'q), eski do'kon jurnaliga `staff.seat_released` yoziladi
  (`reason`: `store_inactive` | `blocked`). `users` qatori qoladi — unga bog'langan tarix (buyurtmalar, smenalar,
  to'lovlar, jurnal) o'z nomini saqlaydi; blok (`blocked_at`) o'sha qatorda qoladi, taklif uni yechmaydi. **Ega o'rni
  hech qachon bo'shatilmaydi**: do'koni o'chirilgan bo'lsa ham ega boshqa do'kon taklifini qabul qila olmaydi
  (`App\Services\Auth\InviteSeats`).
- Shu do'konning **egasi** o'z do'koni taklifini ochsa, roli o'zgarmaydi: 409 `invite_owner_account` (egalik
  `POST /owner/employees/transfer` bilan o'tadi).
- Shu do'konning **kuryeri** boshqa rolga taklifni ochsa, bu ega rolni o'zgartirgani bilan bir xil: yakunlanmagan yetkazishi yoki
  qaytarilmagan taomi bo'lsa 409 `invite_courier_has_deliveries` (hech narsa o'zgarmaydi, taklif kuchda qoladi), bo'lmasa rol o'zgaradi va
  kuryer smenasi yopiladi (`App\Domain\Courier\Staff\CourierWork`).
- Mijoz hisobi (do'konsiz) bo'lgan odam taklifni avvalgidek qabul qiladi; mijoz hisobi o'ziniki bo'lib qoladi.
- Havola shu ishga tushirishning imzolangan ma'lumotida qoladi, shuning uchun Mini App 409 dan keyin so'rovni
  `skip_invite: true` bilan takrorlaydi: odam bor hisobi bilan kiradi va serverning xabarini ko'radi. `skip_invite`
  faqat taklifni chetlab o'tadi (hech qanday huquq bermaydi).
- Botda taklif `/start` yuborgan **odamga** (`message.from.id`) va faqat shaxsiy chatda bog'lanadi; guruhda —
  `employee_link_private_only`, hech kim bog'lanmaydi (audit S6).

**Do'konning o'z boti (audit S2).** Do'kon o'z bot tokenini ushlab turadi va istalgan Telegram id uchun `initData`
imzolay oladi. Shuning uchun bunday bot orqali (`stores.telegram_bot_token` global tokendan farq qilsa) faqat **shu
do'konning xodimlari** kiradi. Mijoz hisobi (global, hamma do'konda ishlaydigan token) qaytarilmaydi ham, yaratilmaydi
ham: 403 «Bu bot orqali tizimga kirib bo'lmaydi». Mijozlar asosiy bot orqali kiradi. Xuddi shu sababdan bunday
bot orqali **taklif ham qo'llanmaydi** (o'z do'konining taklifi bo'lsa ham): token egasi havolani ochmagan odamni
bog'lab, uning boshqa do'kondagi eskirgan o'rinlarini bo'shatib yuborishi mumkin edi. Taklif asosiy botda qabul
qilinadi (`/start invite_…` yoki asosiy bot Mini App'i), shuning uchun har qanday do'konning taklif havolasi asosiy
botga olib boradi (`POST /owner/employees/invite`, `POST /owner/staff`).

**`start_param`: imzolangan va tanadagi (T3, 4-qadam).** Javobga `start: {kind, store_uuid}` qo'shildi (`kind`: `none`,
`campaign`, `referral`, `store`, `invite`, `unknown`). Ikki qiymat hech qachon aralashtirilmaydi:
- **imzolangan** — Telegram `initData` ichida imzolagan `start_param` (`ValidateTelegramInitDataAction::verified`).
  Kampaniya (`c_<kod>`) va restoran havolasi (`s_<uuid>`) atributsiyasi hamda `data.start` **faqat** shundan olinadi.
  `store_uuid` — faol restoran havolasi yoki restoran kampaniyasi bo'lsa, mijoz ilovasi shu restoran sahifasini ochadi.
  Do'konning o'z boti orqali kirishda (token egasi istalgan qiymatni imzolay oladi) u umuman o'qilmaydi;
- **tanadagi** (`start_param` maydoni; uzunlik cheklovi yo'q — 512 belgidan uzun qiymat kirishni rad etmaydi, shunchaki
  hech qaysi havolaga mos kelmaydi) — xodim taklifi, do'st taklifi va `store_<uuid>` uchun eski tashuvchi: imzolangan
  qiymat bo'lmagandagina ishlatiladi. Atributsiya uni hech qachon o'qimaydi. Mijoz ilovasi tanaga
  `Telegram.WebApp.initDataUnsafe.start_param` ni qo'yadi, ya'ni imzolangan qiymatning o'zini: ikkalasi farq qilmaydi.
Mavjud foydalanuvchining oddiy kirishi (havolasiz) uchun qo'shimcha so'rov ham, kesh yozuvi ham yo'q; atributsiya
yozuvi xato bersa ham kirish to'xtamaydi (alohida savepoint). Atributsiya yozuvi foydalanuvchi qatori **saqlangandan
keyin**, alohida yoziladi (bitta tranzaksiyada emas — ataylab: kirish statistika yozuviga bog'lanmaydi); shu sababli
`AttributionRecorder::forNewUser` / `park` tashqi tranzaksiya ichidan chaqirilmaydi. Havolali kirish hech narsaga mos
kelmasa (o'chirilgan kampaniya, faol bo'lmagan restoran) oldingi kirish belgisi (`analytics:launch:<id>`) o'chiriladi.
Qoidalar: [API.md](API.md) "Kampaniyalar".

**Superadmin va RIZQIM jamoasi Telegram yoki SMS bilan kirmaydi (P4-25).** Superadmin (`users.role = super_admin`) va
jamoa a'zolari (`platform`, `users.platform_role` belgilangan) faqat Boshqaruv markazi orqali kiradi (`/admin/auth/*`,
yuqoridagi jadval). `POST /auth/telegram` va `POST /auth/phone/verify` (mijoz ham, `account: staff` ham) ularga hech qachon
token, refresh token yoki yangi hisob bermaydi:
- Telegram id yoki raqam boshqa hisobda ham bo'lsa (mijoz yoki do'kon xodimi), o'sha hisobga kiriladi (Telegram id'da ega >
  menejer > ... > mijoz tartibi o'zgarmagan, superadmin hisobga olinmaydi);
- faqat superadmin/jamoa hisobida bo'lsa — **403** `data.reason = platform_account`, xabar "Bu hisob uchun Telegram yoki
  telefon orqali kirish yopiq. Boshqaruv markazidan kiring.". Hech narsa yaratilmaydi yoki o'zgarmaydi;
- ularning avvalgi oddiy tokenlari (Mini App, mobil, qurilma tokenlari) ishlamaydi (`sanctum` guard rad etadi, 401), refresh
  token yangi token bermaydi (`refresh_invalid`). Faqat `admin` tokeni (`AdminTokenGuard`) ishlaydi.
- Eski `/superadmin/dashboard|stores|locations` endpointlari va Mini App'dagi superadmin ekranlari olib tashlangan; do'kon
  yaratish va platforma ko'rsatkichlari — Boshqaruv markazida. P4-33 da backend'dagi eski veb-panellar ham olib
  tashlandi: jamoa faqat Boshqaruv markaziga, ovqatxona egalari va xodimlari hamkor paneliga kiradi.

**Qurilmani ro'yxatdan o'tkazish (ixtiyoriy).** So'rovga `device` obyekti qo'shilsa
(`{type, uuid?, name?, platform?, app_version?, push_token?}`, `type`: `customer_mobile`, `partner_mobile`,
`courier`, `web`), javobga qo'shimcha maydonlar keladi: `token_expires_at`, `refresh_token`,
`refresh_token_expires_at`, `device`. Bu holda `token` qisqa muddatli bo'ladi. Ilova `device.uuid` ni saqlaydi va
keyingi kirishda yuboradi: o'sha qurilma yangilanadi, yangisi yaratilmaydi. Boshqa odamning uuid'i yuborilsa, yangi
qurilma yaratiladi.

**SMS kod bilan kirish (Telegramsiz ilovalar uchun).**
1. `POST /auth/phone/send-code {phone}` — kod yuboriladi. Javob raqam ro'yxatdan o'tgan-o'tmaganidan qat'i nazar bir xil.
   Audit S3: SMS faqat **hisobi bor** raqamga ketadi (xodimning kirish raqami yoki mijozning tasdiqlangan raqami);
   boshqa raqamga javob aynan shunday («Tasdiqlash kodi yuborildi»), lekin SMS yuborilmaydi — begona odam platforma
   hisobidan istalgan +998 raqamga SMS jo'nata olmaydi. Mijoz ilovasi (`client: customer_mobile`) yangi odamni ham
   ro'yxatdan o'tkazadi: u yerda hisobi yo'q raqamga ham kod ketadi, alohida byudjetlardan (pastda).
   `PHONE_LOGIN_SMS_TO_UNKNOWN_PHONES=true` hamma so'rovda har qanday raqamga yuboradi va bu byudjetlarni chetlab
   o'tadi: qo'yilmaydi. Kirgan
   foydalanuvchining `POST /phone/send-code` so'rovi avvalgidek har qanday raqamga yuboradi.
   X to'lqini 2-bosqich (R4): shu rejimda javob SMS shlyuzini kutmaydi — kod saqlanadi, SMS javob ketgandan keyin
   shlyuzga beriladi, shuning uchun shlyuzning sekinligi, o'z limiti (429) yoki nosozligi javobda ko'rinmaydi (har doim
   200; nosozlik `sms_failures` ogohlantirishida ko'rinadi, foydalanuvchi bir daqiqadan keyin kodni qayta so'raydi).
   Platformaning umumiy SMS byudjeti tugaganda hisobi bor va yo'q raqam bir xil 429 oladi (hisobi yo'q raqam byudjetni
   sarflamaydi). `PHONE_LOGIN_SMS_TO_UNKNOWN_PHONES=true` bo'lsa avvalgidek: SMS javobdan oldin yuboriladi, shlyuz
   limiti 429, nosozligi 500.
   **Qolgan kichik farq (2-bosqich tekshiruvi, kodda o'zgarish yo'q, ma'lum va qabul qilingan):** (a) *vaqt* — hisobi
   bor raqam uchun server kodni saqlaydi (bazaga bitta o'chirish va bitta yozuv) va umumiy byudjet hisoblagichini
   oshiradi, hisobi yo'q raqam uchun esa faqat bitta xesh hisoblanadi va hisoblagich o'qiladi; farq bir necha
   millisekund, tarmoq shovqinidan kichik, lekin juda ko'p o'lchov bilan statistik ajratish nazariy jihatdan mumkin;
   (b) *byudjet* — hisobi bor raqam so'rovi umumiy SMS byudjetidan bittasini sarflaydi, hisobi yo'q raqam sarflamaydi
   (aks holda begona odam SMS yubormasdan byudjetni tugatib, hammaning kirishini to'sib qo'yar edi). Demak byudjet
   chegarasida turgan kuzatuvchi "shu so'rovdan keyin 429 boshlandimi" degan savol orqali raqamni taxmin qilishi
   mumkin: buning uchun u butun platforma byudjetini (daqiqalik yoki sutkalik) deyarli tugatishi kerak, har bir raqam
   esa daqiqasiga 1, soatiga 5 so'rov bilan cheklangan — amalda qimmat va shovqinli, `sms_failures` / throttle
   ogohlantirishlarida ko'rinadi. Farqni butunlay yopish (hisobi yo'q raqamga ham yozuv va byudjet sarfi) byudjetni
   begonalar tugatishiga yo'l ochgani uchun tanlanmadi.
2. `POST /auth/phone/verify {phone, code, device?}` — Telegram javobi bilan bir xil shakl, qo'shimcha `is_new_user`.
   R4: SMS faqat hisobi bor raqamga ketadigan rejimda noto'g'ri kod, urinishlari tugagan kod va umuman yuborilmagan
   kod bir xil 422 matnini oladi («Tasdiqlash kodi noto'g'ri yoki muddati tugagan...») — matn raqamda hisob
   bor-yo'qligini bildirmaydi.

**Kod Telegram bot orqali, SMS — zaxira (31.12.2026, PHASE9_PLAN.md H3a).** Faqat mijoz ilovasi: `send-code` da
`client: customer_mobile` bilan birga `channel: "auto"` yoki `"sms"`. `channel` siz so'rov, xodimlar va Mini App avvalgidek.
- `auto`: raqamda **bitta** nomzod bo'lsa, u Telegram'li, bloklanmagan va o'chirilmagan bo'lsa hamda bot xabarni 2,5 soniyada qabul
  qilsa, kod botdan boradi: `{code: null, channel: "telegram", bot_url}`. Boshqa har qanday holatda SMS, avvalgi qoidalar
  bilan: `{code, channel: "sms"}`. `sms` — botsiz, darhol SMS.
- `verify` da `channel: "telegram"`: to'g'ri kod → **200 sessiya darhol** (son tanlash va "Meniki" savoli yo'q: kod egasining
  Telegram'iga borgan). Noto'g'ri yoki eskirgan kod → o'sha 422 (`code_invalid`, `code_expired`). Bot kodi `channel` siz, SMS kod esa
  `channel: "telegram"` bilan o'tmaydi.
- Xabarda kod bosilsa nusxalanadi (`code` belgisi), ostida bitta tugma **"Kodni nusxalash"** (`copy_text`); havola yo'q. Telegram tugmani rad
  etsa, matn o'sha 2,5 soniya ichida bir marta tugmasiz yuboriladi.
- Bot kodi **bitta hisob va uning o'sha paytdagi `telegram_id` siga** bog'langan. Kirish paytida (hisob qatori qulflanib) qayta
  tekshiriladi. Telegram almashgan, raqamda ikkinchi nomzod paydo bo'lgan yoki hisob o'chirilgan bo'lsa kod o'tmaydi: 422
  `code_invalid`, noto'g'ri kod bilan bir xil. Hisob bloklangan bo'lsa to'g'ri kodga 403 `account_blocked` (noto'g'risiga 422).
- Bot kodi **raqamga egalikni isbotlamaydi**: `phone_verified_at` yangilanmaydi (H5), o'chirilgan hisob belgisi faqat Telegram id
  bo'yicha qo'llanadi. Qurilma tanish bo'ladi, lekin tasdiqlangan (`vouched`) emas: yangi qurilmada 24 soat keshbek bilan to'lab
  bo'lmaydi. Hisobning Telegram'iga "Hisobingizga yangi qurilmadan kirildi" va **"Bu men emas"** boradi (H4).
- Chegaralar: bitta hisobga soatiga 5, kuniga 10 bot kodi, butun platformaga daqiqasiga 60, kuniga 1000; undan keyin SMS (platformaniki
  tugasa jurnalda `customer_app.bot_code`). Telegram "yozib bo'lmaydi" deb rad etgan urinish hisob va platforma chegaralaridan
  olinmaydi: aks holda begona odam ko'p so'rab, botni bloklagan egasini o'sha botdagi tasdiqda, boshqalarni esa botsiz qoldirar edi. SMS byudjetlari sarflanmaydi.
- **Kodni taxmin qilish ehtimoli.** 900 000 xil kod, har kodga 5 urinish, bitta hisobga sutkasiga 30 urinish (SMS kodlarinikidan alohida; tugasa
  `auto` SMS yuboradi). Bitta hisobga: kuniga ko'pi bilan 10 kod × 5 urinish = 50/900 000, ya'ni **18 000 dan 1**; egasi shu kuni 10 ta so'ralmagan
  kod xabarini oladi. Hamma hisobga birga: 1000 kod × 5 urinish = 5000/900 000, ya'ni kuniga **180 dan 1** ehtimol bilan qaysidir bitta
  hisob; buning uchun kamida 100 ta Telegram'li raqam va 5 ta manzil kerak, jurnalda 80% va "used up" qatorlari chiqadi, egasiga H4
  xabari boradi. Shunday hujumda `platform_per_day` ni kamaytiring yoki kalitni o'chiring.
- **Telegram ishlamay qolsa.** Javob bo'lmasa yoki 5xx bo'lsa 45 soniya, 429 da Telegram aytgan muddat (ko'pi 60 soniya) davomida bot umuman
  so'ralmaydi, kod darhol SMS bilan ketadi. Bu hech bir egasi haqida ma'lumot emas: Telegram tasdig'i o'z kuchida.
- **Kechikkan xabar.** 2,5 soniyadan keyin yetib borgan bot xabaridagi kod serverda saqlanmagan va hech narsani ochmaydi; odam SMS'dagi kodni
  teradi (ilova ham SMS ekranini ko'rsatadi, u yerda bot kodi baribir o'tmas edi).
- **Bot bloklangan bo'lsa.** Telegram'ning o'zi "bu odamga yozib bo'lmaydi" desa (403 `bot was blocked by the user`, `user is
  deactivated`, `bot can't initiate conversation`; 400 `chat not found`), SMS ketadi va shu SMS kod to'g'ri terilgach 202
  `approval_required` o'rniga `existing_account` keladi: egasi bloklagan botda tasdiqlay olmaydi. Bu faqat o'sha raqam, hisob va
  Telegram uchun, oxirgi SMS kod amal qilguncha (5 daqiqa; shu orada SMS qayta so'ralsa birga uzayadi). Vaqtinchalik xato (timeout, 429, 5xx, proksi) tasdiqni **bekor qilmaydi**. Egasi oxirgi 24 soatda bir
  kirishni rad etgan bo'lsa ("Bu men emas" yoki noto'g'ri son), tasdiq baribir so'raladi.
- **Qabul qilingan farqlar.** `channel: "telegram"` javobi "bu raqamda Telegram'li hisob bor" degani: egasi kodni qayerdan qidirishni
  bilishi uchun. `sms` javobi sababini aytmaydi: hisob yo'q, Telegram'siz, bir nechta hisob, bot bloklangan yoki chegara tugagani
  bir xil ko'rinadi. **Vaqt** bo'yicha farq qoladi: `auto` da bot javobi kutiladi (odatda soniyadan kam, ko'pi 2,5 s), shuning uchun sekin
  `sms` javobi "Telegram'li hisob bor, lekin xabar bormadi" ekanini bildirishi mumkin. Yopilmadi: buning uchun hamma sekin javobni
  kutishi kerak bo'lardi.
- `CUSTOMER_BOT_CODE_ENABLED=false`: `auto` ham SMS yuboradi, yo'ldagi bot kodlari o'ladi. Kod, raqam, chat id va token jurnalga
  yozilmaydi.

**Kod so'rash chegaralari** (`OtpSendLimits`; sonlar, eng yomon kun va tez qisish: [OPERATIONS.md](OPERATIONS.md) 28-bo'lim).
Bitta raqam daqiqasiga 1, soatiga 5 ta, qaysi manzildan so'ralsa ham; kirgan odam ham shunday. Bot kodining daqiqasi alohida: daqiqasiga
bitta SMS **va** bitta bot kodi, ya'ni `telegram` javobidan keyin SMS darhol so'raladi, SMS'ga aylangan `auto` esa SMS hisoblanadi;
soatlik 5 ta ikkalasi uchun umumiy. SMS daqiqasi tugamagani uchun rad etilgan `auto` soatlik 5 tadan olmaydi, `Retry-After` esa ikkala
daqiqaning uzunrog'i. Kirmagan odamni faqat manzilidan
taniymiz, manzil esa bitta odam emas (mobil operator yoki do'kon Wi-Fi'i ortida ko'pchilik), shuning uchun manzilga keng
chegara: daqiqasiga 10, soatiga 60, kuniga 200 (`SMS_OTP_ADDRESS_PER_*`). Bu mijoz ilovasi, hamkor va kuryer ilovalari hamda
hamkor paneliga birdek: hammasi shu bitta yo'ldan so'raydi va so'rovdagi hech bir belgi kim so'rayotganini isbotlamaydi.
Kassa bu yo'lni ishlatmaydi (PIN). «Qayta yuborish»ni ketma-ket bosgan odam qo'shnilarining ulushini sarflamaydi (avval raqam
tekshiriladi), manzil tufayli rad etilgan so'rov esa raqamning soatlik 5 tasidan olmaydi. Rad javobi (429) matnida va
`Retry-After` da qachon qayta urinish aytiladi. Mijoz ilovasida hisobi yo'q raqamlarga yana: manzildan kuniga 40, bitta raqamga
kuniga 5 SMS, platformaga kuniga 300; oshsa javob o'sha 200, SMS ketmaydi (hisob bor-yo'qligi bilinmasin).

**Kodni tekshirish chegarasi** (`throttle:otp-verify`: `verify` va `select-account`). Mijoz ilovasi va xodimlar (hamkor, kuryer; `account: "staff"`)
uchun bir xil: bitta raqam (yoki `selection_token`) daqiqasiga 10, qaysi manzildan bo'lsa ham; bitta manzil daqiqasiga 60. Do'kon Wi-Fi'idagi
kuryerlar bir-birini to'xtatib qo'ymaydi. Kodni topib olishdan kodning o'z chegaralari saqlaydi (pastda). Kassa bu yo'lni ishlatmaydi.

Kod 5 daqiqa amal qiladi, 5 marta tekshirish mumkin. Yangi kod so'ralsa,
oldingisi o'chmaydi: muddati tugaguncha oxirgi **ikkita** kod qabul qilinadi (har birining o'z 5 ta urinishi bor), biri
to'g'ri kelsa ikkalasi ham sarflanadi. Shunda begona odam qayta-qayta kod so'rab, egasi terayotgan kodni bekor qila
olmaydi. Bitta raqam uchun barcha kodlar bo'yicha jami sutkasiga 30 ta urinish
(`auth.phone_verification.max_attempts_per_day`), keyin "Bugun urinishlar soni tugadi" (422).

**Xodim sifatida SMS bilan kirish (P1-36: hamkor paneli, xodim ilovalari).** `POST /auth/phone/verify` ga
`account: "staff"` va `device` (`type`: `web`, `partner_mobile` yoki `courier`) qo'shiladi. Shunda mijoz hisobi
qidirilmaydi va hech qanday hisob yaratilmaydi: shu raqam **kirish raqami** bo'lgan do'kon xodimi (ega, menejer, kassir,
ofitsiant, oshpaz, kuryer) kiradi. Javob oddiy kirish bilan bir xil (`user`, `store`, refresh token, `device`); sessiya
doim qurilmaga bog'langan (refresh token oilasi, ega "Qurilmalar" da ko'radi va o'chira oladi), xodim PIN sessiyasi
emas (`not-staff-session` yo'llari ochiq, faqat roldagi ruxsatlar bilan). Har kirish jurnalga yoziladi (`staff.signed_in`).
Kod cheklovlari (5 urinish, sutkasiga 30 ta, kod bir martalik) xuddi yuqoridagidek.

- Kirish raqami — `users.phone_verified_at` belgilangan raqam: xodim uni o'zi SMS kod bilan tasdiqlagan (Mini App yoki
  ilovada `POST /phone/verify-code`), yoki hisob ustidan vakolati borlar yozgan: ovqatxona yaratilganda egasining
  arizadagi raqami (`StoreProvisioner`), Boshqaruv markazidagi ovqatxona kartasi → «Kirish raqami» (`PUT /admin/stores/{id}/owner-login-phone`,
  `admin.stores.impersonate`), ega yoki menejer hamkor panelining Xodimlar sahifasida (`POST/PATCH /owner/staff`, menejer —
  o'zidan pastdagilarga). Bir do'konda bitta raqam bitta xodimga. Profilda kodsiz o'zgartirilgan raqam kirish raqami
  bo'lmaydi.
- **Raqam qanday tasdiqlangani saqlanadi (P1-34)** — `users.phone_verified_via`: `sms` (egasi kodni o'zi kiritgan) yoki
  `vouched` (ega, menejer yoki superadmin yozgan). Ustunning o'zi API javoblarida ko'rinmaydi; P2-30 dan xodimlar ro'yxati
  (`GET /owner/staff`) uni `login_phone_proof` (`sms` | `vouched` | kirish raqami bo'lmasa `null`) sifatida beradi: forma
  `sms` raqamni oldindan qulflaydi, rad javobini kutmaydi. Migratsiyadan oldin tasdiqlangan raqamlar
  `sms` deb belgilanadi (ega yozgan raqam shu reliz bilan paydo bo'ladi). Xodimlar formasida:
  - raqam faqat forma uni haqiqatan **o'zgartirganda** kirish raqami bo'ladi: boshqa maydonni (ism, filial) saqlash xodim
    profilida o'zi yozgan raqamni tasdiqlamaydi;
  - xodimning o'zi SMS bilan tasdiqlagan raqamini formada almashtirib ham, o'chirib ham bo'lmaydi ("Bu raqamni xodimning
    o'zi SMS kod bilan tasdiqlagan..." xatosi). Raqam almashsa, xodim yangisini ilovada SMS kod bilan tasdiqlaydi;
    ishdan ketgan xodim o'chiriladi yoki roli o'zgartiriladi;
  - menejer o'zidan pastdagi xodimning (ega yoki menejer yozgan, `vouched`) raqamini baribir o'zgartira oladi — bu uning
    vakolati. Shuning uchun har bir o'zgarish jurnalga yoziladi (pastda) va ega uni ko'radi.
- Kirish raqami qo'yilsa, o'zgarsa yoki o'chirilsa (xodimlar formasi, superadmin "SMS bilan kirishni yoqish", do'kon
  yaratish ustasi, superadmin foydalanuvchini tahrirlaganda raqam yoki rol o'zgarib kirish
  raqami yo'qolsa) — jurnalga `staff.login_phone_set` / `staff.login_phone_changed` / `staff.login_phone_cleared` yoziladi
  (raqam niqoblangan, `via` va `previous_via` bilan). O'zgarsa yoki o'chirilsa, xodimning **ilovadagi barcha sessiyalari**
  (refresh token oilalari va ularning access tokenlari, barcha qurilmalarda; push tokenlar ham tozalanadi) darhol
  yopiladi: eski raqam bilan kirgan kishi qaytadan kira olmaydi. Mini App tokeni (Telegram) va terminal PIN sessiyalari
  qoladi: ular raqamga emas, Telegram hisobiga va PIN'ga bog'langan.
- **Boshqa do'kon va tanlash ro'yxati.** Raqamni har bir do'kon o'z xodimi uchun yozadi, shuning uchun istalgan do'kon
  egasi begona raqamni o'z xodimiga yozib, raqam egasining tanlash ro'yxatiga o'z do'konini qo'shishi mumkin (u hisobga
  faqat raqam egasi kirganda va o'zi tanlaganda kiriladi). Ro'yxatda har bir hisobning **do'kon nomi** (sarlavha), roli
  va filiali ko'rsatiladi, notanish do'kon tanlanmasin. Qo'shimcha qoida: raqam egasi uni **boshqa do'kondagi xodim
  hisobida SMS bilan tasdiqlagan** bo'lsa, u ishlamaydigan do'kon bu raqamni xodimlar formasida yoza olmaydi (xato
  xabari). Bunday xodim raqamsiz qo'shiladi va taklif havolasi orqali kirib raqamini o'zi tasdiqlaydi, yoki superadmin
  "SMS bilan kirishni yoqish" bilan yoqadi. Faqat `vouched` raqam uchun bu cheklov yo'q (egasi uni hali isbotlamagan).
- Raqam hech qaysi xodimniki bo'lmasa (faqat mijozniki yoki hech kimniki) — **403** `data.reason = staff_account_not_found`,
  hech narsa o'zgarmaydi. Do'konsiz hisoblar bu yo'l bilan kirmaydi. Raqam faqat superadmin/jamoa hisobida bo'lsa —
  **403** `data.reason = platform_account` (yuqorida, P4-25).
- Raqam bir nechta xodim hisobida bo'lsa (bir odam ikki do'konda) — **409** `data.reason = account_selection_required`,
  `data.accounts` (`user_id`, `name`, `role`, `role_label`, `store {id, name}`, `branch`) va `data.selection_token`
  (5 daqiqa, bir martalik — bir vaqtda yuborilgan ikki so'rovdan ham faqat bittasi o'tadi; serverda faqat xeshi saqlanadi). Kod shu bilan sarflangan. Ilova hisobni tanlab
  `POST /auth/phone/select-account {selection_token, user_id, device}` yuboradi. Noto'g'ri, eskirgan, ishlatilgan token yoki
  ro'yxatda bo'lmagan hisob — **422** `selection_invalid` (token baribir sarflanadi; qaytadan kod so'raladi).
- Hamkor paneli tokenni brauzerga bermaydi: u httpOnly cookie'da (`partner/web/README.md`).

**Do'kon tekshiruvchisi: Google Play uchun SMS'siz kirish (`StaffReview`, `config/staff_review.php`).** Standart o'chiq. Yoqish tartibi:
[PLAY_CONSOLE.md](PLAY_CONSOLE.md), «App access». Shu `POST /auth/phone/verify` (`account = staff`) orqali, alohida yo'l yo'q.

- Har ilovaning o'z raqami va kodi bor: hamkor ilovasi — **menejer**, kuryer ilovasi — **kuryer**. Kod faqat o'z ilovasida (`device.type`) o'tadi;
  panel, mijoz ilovasi va ikkinchi ilovada o'tmaydi.
- Hisobni dastur ochmaydi: sozlamadagi bitta do'kon (`STAFF_APP_REVIEW_STORE_ID`) egasi xodim qilib qo'shadi. Kirish faqat raqam bazada **bitta**
  qatorda bo'lsa ishlaydi va u qator shu do'konning shu roldagi xodimi, SMS yoki Telegram bilan hech qachon kirilmagan, bloklanmagan bo'lsa. Raqam
  yana birovda (mijoz, boshqa do'kon xodimi, RIZQIM jamoasi) chiqsa, kirish o'zi yopiladi.
- Kod doimiy bo'lgani uchun har urinish oddiy koddagi kundalik chegaraga (`max_attempts_per_day`, 30) sanaladi, solishtirish doimiy vaqtda. Rad
  javobi noto'g'ri SMS kodniki bilan bir xil. Bu raqamga SMS yuborilmaydi.
- Birinchi kirishda `users.is_app_review = true`: ruxsatlar qisqa ro'yxatga torayadi (rolda ko'proq bo'lsa ham), raqamini ichkaridan
  almashtirib bo'lmaydi. Sozlama o'chirilsa access tokenlari 401 oladi, refresh oilasi yopiladi.
- Yopilgan hisobga (`isClosed`: sozlama o'chirilgan yoki raqam xodimdan olingan) yangi buyurtma signali ham, push ham, Telegram ham bormaydi, telefoni
  «javob bera oladigan» deb sanalmaydi. **Ochiq soket:** yangi obuna rad etiladi (kanal keshi ham bu hisobni eslamaydi), `courier.{id}` ga unga oid
  hodisa yuborilmaydi. `store.{id}` / `branch.{id}` umumiy kanal: Reverb soket ortida kim turganini bilmaydi, bitta odamnikini uzib bo'lmaydi, shuning
  uchun raqam olingan menejerning ochiq soketi uzilguncha hodisalarni (faqat id va holat) eshitadi. Sozlama o'chirilib `docker compose up -d` qilinsa
  `reverb` ham qayta yaratiladi va hamma soket uziladi.
- Raqam va kod jurnalga, logga va `app:check-production` chiqishiga yozilmaydi. Tekshiruv buyrug'i yoqilganini har safar ogohlantiradi, oson kodni,
  ikki ilovada bir xil raqam yoki kodni va do'konsiz sozlamani rad etadi.
- Faqat kod almashtirilsa, eski kod bilan ochilgan sessiyalar qoladi: ularni yopish uchun sozlamani o'chiring yoki raqamni xodimdan oling.

**Telefonni tasdiqlash (kirgan foydalanuvchi uchun).** `POST /phone/send-code` va `POST /phone/verify-code` avvalgidek
ishlaydi; tasdiqlangan raqam `users.phone_verified_at` bilan belgilanadi. Profilda kodsiz o'zgartirilgan raqam
tasdiqlanmagan hisoblanadi.

### Hisoblarni telefon bo'yicha birlashtirish

Bir mijoz Telegram va mobil ilovada bitta hisobga ega bo'lishi uchun **faqat SMS bilan tasdiqlangan** raqam ishlatiladi.
Kodsiz yozilgan raqam hech qachon hisoblarni bog'lamaydi: aks holda kimdir begona raqamni o'z profiliga yozib, o'sha
odamning mobil kirishini o'z hisobiga tushirishi mumkin edi.

- **Mobil ilovada SMS bilan kirish:** shu tasdiqlangan raqamli mijoz bitta bo'lsa, o'sha hisobga kiriladi; yo'q bo'lsa,
  yangi mijoz yaratiladi; ikki va undan ko'p bo'lsa — **409**, hech narsa o'zgarmaydi.
- **Mini App'da raqamni tasdiqlash:** raqam boshqa mijozga tegishli bo'lmasa, saqlanadi. Tegishli bo'lsa va joriy
  Telegram hisobi bo'sh bo'lsa (buyurtma, manzil, keshbek, shikoyat, baho, taklif qilingan do'st yo'q) va u boshqa
  hisobda Telegram bo'lmasa — Telegram o'sha hisobga ko'chiriladi (`account_linked: true`), eski tokenlar o'chiriladi,
  Mini App keyingi 401 da avtomatik qayta kiradi va birlashtirilgan hisobga tushadi. Boshqa hollarda — **409**
  (`data.reason = phone_linked_to_another_account`), hech qanday ma'lumot o'chirilmaydi. Bunday hisoblarni birlashtirish
  qo'llab-quvvatlash xizmati orqali qo'lda qilinadi.
- Xodim hisoblari (ega, menejer va boshqalar) bu qoidaga kirmaydi: ular mijoz hisobi bilan birlashmaydi. Xodim o'z
  hisobiga "Xodim sifatida SMS bilan kirish" orqali kiradi (yuqorida).
- Eski foydalanuvchilarda `phone_verified_at` bo'sh: ular raqamini bir marta qayta tasdiqlaganda bog'lanadi.
- Xodim uchun ega yoki superadmin yozgan (`vouched`) raqam hech qachon mijoz hisobiga kiritmaydi va bog'lamaydi: u faqat
  `phone_verified_via = sms` raqamlarni hisobga oladi. Hisob do'kon rollaridan chiqsa (masalan, superadmin mijozga
  aylantirsa), `vouched` tasdiq o'chiriladi (SMS bilan tasdiqlangani qoladi).

## 2. Refresh token

- `POST /auth/refresh {refresh_token, device_uuid}` — eski refresh token sarflanadi, yangi juftlik qaytadi
  (`token`, `token_expires_at`, `refresh_token`, `refresh_token_expires_at`, `device`).
- Bazada faqat SHA-256 xeshi saqlanadi. Har bir refresh token bitta qurilmaga bog'langan.
- **Qayta ishlatishni aniqlash:** sarflangan refresh token yana kelsa (yoki boshqa qurilma uuid'i bilan kelsa), butun
  "oila" (shu kirishdan boshlangan barcha refresh va access tokenlar) bekor qilinadi, foydalanuvchi qaytadan kiradi.
  Javob 401, `data.reason`: `refresh_reused`, `refresh_invalid` yoki `refresh_expired`.
- Ilova bitta refresh so'rovini bir vaqtda faqat bir marta yuborishi kerak (single-flight), aks holda ikkinchi so'rov
  qayta ishlatish deb hisoblanadi.
- **Javob yo'qolsa.** Server tokenni almashtirgan, lekin javob ilovaga yetmagan bo'lsa (tarmoq uzilishi), ilova o'sha
  sarflangan token bilan qayta so'raydi. Server buni kechirsa, oila bekor qilinmaydi: yetib bormagan juftlik o'chiriladi
  va yangisi beriladi. Qachon kechirishi ilovaga bog'liq:
  - **Telefon ilovalari** (`customer_mobile`, `courier`, `partner_mobile`): javob yetganini vaqt emas, **ishlatilgani**
    ko'rsatadi. Yangi juftlikning refresh tokeni ham, access tokeni ham **biror marta ishlatilmagan** bo'lsa, eski token
    sarflangandan keyin 3 kun ichida (`AUTH_REFRESH_REPEAT_DAYS`; `0` — quyidagi 30 soniyalik qoida), ko'pi bilan 10 marta
    (`auth.tokens.refresh_repeat_max`) qayta so'rashi mumkin. Muddat token sarflangan paytdan sanaladi, takror uni
    uzaytirmaydi; eski token yoki yangi juftlikning o'z muddati tugagan bo'lsa ham rad etiladi. Yangi juftlikdan biror
    narsa ishlatilgan bo'lsa, eski token darhol (30 soniya ichida ham) qayta ishlatish hisoblanadi.
  - **Qolganlari** (veb-panel): 30 soniya ichida (`auth.tokens.refresh_grace_seconds`, ko'pi bilan 60) va **bir marta**,
    yangi refresh token hali ishlatilmagan bo'lsa.
  - Boshqa qurilmadan, muddatidan yoki sonidan ortiq kelsa — oldingidek `refresh_reused`, butun oila yopiladi.
- **Access token ishlatilgani qanday bilinadi.** `personal_access_tokens.last_used_at`: token bilan kirgan birinchi so'rov
  uni darhol yozadi — javob 200, 403, 422 yoki 429 bo'lishidan qat'i nazar, web socket ruxsati ham
  (`SANCTUM_LAST_USED_AT_THROTTLE_MINUTES` faqat keyingi yozuvlarni siyraklashtiradi). So'rovlarga hech narsa qo'shilmagan.
  Qatori yo'q token «ishlatilgan» hisoblanadi; `auth:prune-tokens` shuning uchun hech ishlatilmagan access token qatorini
  uning refresh tokeni tirik turguncha saqlaydi (muddati o'tgan, u bilan kirib bo'lmaydi), Mini App'ga kirish ham qurilma
  tokenlariga tegmaydi (`GenerateAuthTokenAction`). `sanctum.last_used_at`
  o'chirilsa, telefon ilovalari uchun ham 30 soniyalik qoida ishlaydi.
- **O'g'irlangan nusxa.** Telefon yangi juftlikni ishlatgan bo'lsa, eski tokenning nusxasi oilani yopadi. Nusxa telefondan
  oldin ishlatilsa, o'g'ri juftlik oladi, lekin telefonning keyingi refresh'i yopilgan tokenni yuboradi va oila baribir
  yopiladi; telefon javobni olmagan bo'lsa, uning o'z takrori ham shunday qiladi (o'g'ri juftlikni ishlatgan).
- Bir tokenning ikkita takrori bir vaqtda kelsa, navbat bilan bajariladi va oxirida bitta yaroqli juftlik qoladi. Chiqish,
  qurilmani o'chirish, bloklash yoki yordam xizmati sessiyalarni yopishi bilan bir vaqtda kelsa, ular ustun: takror yo'l
  beradi, uning juftligi ham yopiladi. Kerakli qator 2,5 soniyadan uzoq band bo'lsa — 503 `server_busy`, hech narsa
  sarflanmaydi, ilova qayta so'raydi. Muddat vaqt bilan o'lchanadi (`auth.tokens.refresh_lock_wait_ms`): bazada
  `lock_timeout` qo'yilgan bo'lsa ham ko'paymaydi; urinishlar orasi uzayib boradi (jami 10-15 ta), chunki har biri
  PostgreSQL jurnaliga bitta ERROR yozadi.
- **Sessiyani yopadigan har qanday kod** refresh tokenlarni `TokenService::revokeRefreshTokens()` orqali bekor qiladi va
  access tokenlarni undan keyin o'chiradi: bitta oddiy `UPDATE` shu paytda ketayotgan yangilash qo'shgan tokenni ko'rmaydi.
- Shu qurilmada qaytadan kirilsa (yangi oila boshlansa), qurilmaning eski oilalari bekor qilinadi: eski refresh token va
  access token ishlamay qoladi.
- `POST /auth/logout` — joriy sessiya (qurilma bo'lsa, uning refresh tokenlari ham). `POST /auth/logout-all` — barcha
  qurilmalardagi barcha sessiyalar (Mini App va xodim PIN sessiyalari ham).

## 3. Qurilmalar

`devices` jadvali: `uuid`, `user_id` (shaxsiy ilova) yoki faqat `store_id`/`branch_id` (terminal), `type`
(`pos`, `kds`, `courier`, `partner_mobile`, `customer_mobile`, `web`), `name`, `platform`, `app_version`,
`push_token` (P1-22 uchun, API javoblarida ko'rinmaydi), `last_seen_at`, `revoked_at`.

| Endpoint | Kim | Nima qiladi |
|---|---|---|
| `GET /devices` | kirgan foydalanuvchi | o'z faol qurilmalari |
| `POST /devices` | kirgan foydalanuvchi | qurilmani ro'yxatga olish yoki yangilash (`uuid` bilan), push token |
| `DELETE /devices/{uuid}` | kirgan foydalanuvchi | o'z qurilmasini o'chirish |
| `PUT /devices/{uuid}/push-token`, `DELETE /devices/{uuid}/push-token` | kirgan foydalanuvchi | o'z qurilmasining push tokenini qo'yish yoki olib tashlash (P1-22, `docs/PUSH.md`); chiqishda server o'zi tozalaydi |
| `GET/PUT /me/notification-preferences` | kirgan foydalanuvchi | xabar turlari va kanallari (Telegram, push) sozlamalari (`docs/PUSH.md`, 5-bo'lim) |
| `GET /owner/devices` | `devices.view` | do'kon qurilmalari (`type`, `include_revoked`) |
| `PATCH /owner/devices/{uuid}` | `devices.manage` | nomini o'zgartirish |
| `POST /owner/devices/{uuid}/revoke` | `devices.manage` | o'chirish: undagi barcha token va sessiyalar darhol yopiladi. Kassada yuborilmagan oflayn amallar bo'lsa `409 pending_ops` (`data.pending_ops`, `data.oldest_op_at`); `confirm_pending: true` bilan ikkinchi tasdiqdan keyin o'chiriladi (panelda "Baribir uzish") |

Bitta foydalanuvchida ko'pi bilan 20 ta faol qurilma; ortig'i (eng eskisi) avtomatik o'chiriladi. Filialga biriktirilgan
menejer faqat o'z filialining qurilmalarini ko'radi. Boshqa do'kon qurilmasi 404 bo'ladi.

Xodimning shaxsiy ilovasini (`user_id` bor qurilma) faqat uning o'zi yoki undan yuqori rol ko'radi va boshqaradi
(ega > menejer > boshqa xodimlar): menejer eganing yoki boshqa menejerning telefonini ko'rmaydi, o'chira olmaydi (404).
Terminallar (`user_id` yo'q) uchun qoidalar o'zgarmagan. Panelda ham xuddi shunday.

## 4. POS/KDS terminalni ulash

1. Ega yoki menejer `POST /owner/devices/pairing-codes {type: pos|kds, branch_id?, name?}` yoki panelda
   "Sozlamalar → Qurilmalar → Ulash kodini yaratish" orqali 8 belgili kod oladi (`ABCD-EFGH` ko'rinishida; Crockford base32: raqamlar va
   I, L, O, U dan tashqari bosh harflar). Kod 10 daqiqa amal qiladi, bir marta ishlatiladi; bir
   do'konda bir vaqtda ko'pi bilan 5 ta faol kod; bir kishi daqiqasiga 5 ta, soatiga 30 ta kod yarata oladi. Filial
   menejeri faqat o'z filiali uchun kod yaratadi.
2. Terminal `POST /devices/pair {code, name?, platform?, app_version?}` yuboradi (kod chiziqcha bilan yoki usiz, katta-kichik
   harf farqi yo'q; O → 0, I/L → 1 deb o'qiladi) (token kerak emas) va
   `{token, device, store, branch}` oladi. Bu terminalning o'z tokeni (`terminal` huquqi bilan): u foydalanuvchi emas,
   oddiy API'ga (`auth:sanctum`) kira olmaydi, faqat terminal endpointlariga (`auth:device`).
3. Kod bazada faqat HMAC ko'rinishida (APP_KEY bilan) saqlanadi. Noto'g'ri, ishlatilgan yoki eskirgan kodga bir xil
   javob: 422 `pairing_invalid`. Urinishlar bir IP'dan daqiqasiga 10 ta, bir tarmoqdan (IPv4 /24, IPv6 /64) daqiqasiga
   30 ta. Butun platforma uchun umumiy bloklash yo'q (aks holda kimdir hamma terminallarning ulanishini to'xtatib
   qo'yishi mumkin edi): daqiqasiga 600 tadan ko'p urinish bo'lsa, log'ga ogohlantirish yoziladi
   (`auth.pairing.alert_attempts_per_minute`).

Terminal endpointlari (`Authorization: Bearer <terminal token>`):

| Endpoint | Nima qiladi |
|---|---|
| `GET /terminal` | terminal, do'kon va filial; P2-30: `branches` — terminal real-time kanaliga qo'shila oladigan filiallar (filialga ulangan — o'z filiali; filialsiz — do'konning hamma filiallari, KDS har biriga obuna bo'ladi) |
| `GET /terminal/staff` | PIN o'rnatilgan, shu terminalda ishlay oladigan xodimlar (PIN klaviaturasi uchun); P2-30: `?role=cook,manager` — faqat shu rollar (noma'lum rol — 422) |
| `POST /devices/{uuid}/staff-session` | xodim PIN bilan kiradi |
| `DELETE /devices/{uuid}/staff-session` | terminaldagi xodimni chiqarish (ekran qulfi, smena oxiri) |
| `DELETE /terminal` (P2-33) | terminal o'zini uzadi (KDS ulanishni unutishdan oldin): egasining `POST /owner/devices/{uuid}/revoke` bilan bir xil — qurilma bekor qilinadi, uning tokeni va undagi barcha PIN sessiyalari darhol ishlamaydi, jurnalda `device.revoked` (`self_revoked: true`, terminal bilan). Daqiqasiga 6 ta. Qayta ulash — yangi kod bilan |

Terminal tokeni bilan real-time obunasi ham imzolanadi (P2-11): `POST /api/broadcasting/auth` uni qabul qiladi, lekin
terminal faqat o'z filialining `private-pos-branch.{branchId}` kanaliga qo'shiladi (filialsiz ulangan terminal — do'konning
istalgan filiali). Buyurtmalarni o'qish va o'zgartirish — xodim PIN sessiyasi bilan ([API.md](API.md), 9.1-bo'lim).

Terminal tokeni `AUTH_DEVICE_TOKEN_TTL_DAYS` gacha yoki ega o'chirguncha amal qiladi. Global
`SANCTUM_TOKEN_EXPIRATION` unga ta'sir qilmaydi. Shuning uchun rejalashtirilgan tozalash `sanctum:prune-expired`
o'rniga `auth:prune-tokens` (u terminal tokenlarini o'chirmaydi). **`sanctum:prune-expired` ni qo'lda ishga
tushirmang** — u barcha terminallarni uzib qo'yadi.

## 5. Xodim PIN kodi va terminal sessiyasi

- Ega yoki menejer `PUT /owner/staff/{id}/pin {pin}` (yoki panelda "PIN o'rnatish") bilan 4–6 xonali PIN qo'yadi,
  `DELETE /owner/staff/{id}/pin` bilan o'chiradi. Ega do'kondagi hammaga (o'ziga ham) qo'ya oladi; menejer — o'z
  filialidagi o'zidan pastdagi xodimlarga (kassir, ofitsiant, oshpaz) va o'ziga. PIN faqat ega, menejer, kassir,
  ofitsiant va oshpaz uchun.
- Oddiy PIN'lar qabul qilinmaydi: bir xil raqamlar (0000), ketma-ket (1234, 4321, 7890), takrorlanuvchi (1212, 123123)
  va keng tarqalgan kodlar (2580 va boshqalar).
- PIN faqat bcrypt xeshi bilan saqlanadi. Birinchi PIN qo'yilganda xodimga do'kon ichida yagona 4 xonali **xodim kodi**
  (`staff_code`) beriladi: terminalda ismni tanlash o'rniga terilishi mumkin.
- `POST /devices/{uuid}/staff-session {user_id | staff_code, pin}` — terminal tokeni bilan. Javob:
  `{token, expires_at, user, permissions}`. Bu xodimning o'z tokeni (oddiy API'ga kira oladi, xodim huquqlari bilan),
  terminalga bog'langan va `AUTH_STAFF_SESSION_TTL` (12 soat) amal qiladi.
- **Xodim sessiyasi faqat buyurtma va kassa ishi uchun.** Token faqat `staff-session` huquqiga ega va quyidagi
  endpointlar uni 403 bilan rad etadi (`data.reason = staff_session_not_allowed`, `not-staff-session` middleware): moliya
  va pul yechish (`/owner/finance*`, `/owner/payouts`), sozlamalar (`/owner/settings*`), xodimlar (`/owner/employees*`),
  ruxsatlar jadvali (`/owner/permissions`), PIN va rol (`/owner/staff/*`), qurilmalar va ulash kodlari (`/devices*`,
  `/owner/devices*`), harakatlar jurnali (`/owner/audit-logs`), `POST /auth/logout-all`, profil va telefon
  (`POST /user/profile`, `/phone/send-code`, `/phone/verify-code`); P2-12 dan: filiallarni o'zgartirish
  (`POST/PATCH/DELETE /owner/branches*`), hududlar (`/owner/delivery-zones*`), xodimlar (`/owner/staff`), moliya tarixi
  (`/owner/finance/ledger`, `/owner/finance/wallet`, `GET /owner/payouts`, `/owner/payments`). Ega va menejer terminalga PIN bilan kirib buyurtmalar
  bilan ishlashi mumkin, lekin bu amallar uchun o'z ilovasi yoki panel orqali kiradi.
- Terminalda yangi xodim kirsa, oldingisining sessiyasi yopiladi. PIN o'zgarsa yoki o'chirilsa, terminal o'chirilsa —
  sessiyalar darhol yopiladi.
- Xodim boshqa filial terminaliga kira olmaydi (do'kon bo'yicha ishlaydigan xodim — istalgan filialga).
- **P2-33: PIN sessiyasi hamma joyda terminal filiali bilan ishlaydi.** Filialga ulangan terminaldagi sessiya (ega va
  filialsiz xodim ham) faqat shu filial bilan: `/staff/*` dan tashqari eski `POST /orders/{uuid}/status`,
  `/orders/{uuid}/assign-courier`, `GET /orders`, `GET /couriers`, hisobotlar va CSV (`/owner/reports/*`), `GET
  /owner/analytics`, `POST /reports/export`, filiallar ro'yxati va menyu ham (`PermissionService::actingBranchId`).
  Boshqa filial buyurtmasi — 404, boshqa filial filtri — 403. Terminali topilmaydigan sessiya (qurilma yo'q, terminal
  emas; bekor qilingan terminal tokeni kirishda 401) hech narsa qila olmaydi: ruxsatli marshrutlar 403, ro'yxatlar bo'sh
  (yopiq holatda ishdan chiqadi, butun do'konga ochilmaydi).
- **Bloklash:** bitta terminalda bitta xodim uchun `AUTH_PIN_MAX_ATTEMPTS` (5) noto'g'ri urinishdan keyin, yoki
  do'konning barcha terminallarida jami `AUTH_PIN_MAX_ATTEMPTS_PER_USER` (10) noto'g'ri urinishdan keyin (terminal
  almashtirish hisobni nolga tushirmaydi) `AUTH_PIN_LOCKOUT_SECONDS` (60 soniya) bloklanadi, keyingi har bir xatoda vaqt
  ikki baravar oshadi (eng ko'pi 1 soat). Javob 429 va `Retry-After`. **To'g'ri PIN hisobni nolga tushirmaydi**
  (audit S7): hisob shu xodimning PIN'iga qilingan hamma urinishlarniki, shuning uchun egasi har kirganida uni tozalash
  PIN'ni taxmin qilayotgan odamga yangi urinishlar berardi. Xato urinish faqat eskirib chiqadi:
  `AUTH_PIN_FAILURE_WINDOW_SECONDS` (1 soat) dan keyin hisoblanmaydi; bloklash o'z vaqtini o'taydi. Hisob aynan
  **shu PIN**niki (kalitda PIN avlodi, `users.pin_set_at`): ega yoki menejer PIN'ni yangilasa yoki tiklab qayta qo'ysa,
  hisob toza boshlanadi — begona urinishlar sabab bloklangan xodim yangi PIN bilan darhol kiradi. Taxmin qilayotgan
  odam avlodni o'zgartira olmaydi: uni faqat PIN o'rnatish (boshqaruvchining o'z kirishi bilan) o'zgartiradi.
  Bitta xodim uchun urinishlar navbat bilan (cache lock ostida) tekshiriladi: bir vaqtda yuborilgan so'rovlar ham
  bittadan hisoblanadi, chegaraga yetgach qolganlari PIN tekshirilmasdan 429 bilan rad etiladi. Qo'shimcha: terminal bo'yicha
  daqiqasiga 10 ta, bir IP'dan 60 ta urinish.
- Noto'g'ri PIN, mavjud bo'lmagan xodim, boshqa do'kon xodimi, PIN'i yo'q xodim, RIZQIM bloklagan xodim — hammasiga bir
  xil javob va bir xil bcrypt ishi: terminal orqali kim borligini bilib bo'lmaydi. Bloklangan xodim (ega, menejer ham)
  terminal ro'yxatida yo'q, PIN'i kirishga ham, menejer tasdig'iga ham yaramaydi; bloklashda PIN sessiyalari yopiladi va
  hali ishlatilmagan tasdiqlari bekor bo'ladi (review W3).

## 6. Rollar va ruxsatlar

Rollar: `super_admin`, `owner` (ega), `manager` (menejer), `cashier` (kassir), `waiter` (ofitsiant), `cook`
(oshpaz), `hostess` (hostes, P6-24), `courier` (kuryer), `customer` (mijoz). Kassir, ofitsiant, oshpaz va hostes — yangi
rollar; ular do'konsiz bo'la olmaydi (POS/KDS ilovalari uchun). Hostes terminalda PIN bilan kiradi; standart ruxsatlari:
`orders.view`, `tables.manage`, `menu.view`, `bookings.manage`, `hostess.manage` (to'lov, buyurtma ochish va chegirma
yo'q); ega uni "Ruxsatlar" sahifasida o'zgartiradi.

Standart jadval (`App\Services\Auth\RolePermissions`). Superadmin hamma narsaga ega. `orders.refund` hozircha faqat
superadmin uchun.

| Ruxsat | Ma'nosi | Ega | Menejer | Kassir | Ofitsiant | Oshpaz | Kuryer |
|---|---|:-:|:-:|:-:|:-:|:-:|:-:|
| `orders.view` | Buyurtmalarni ko'rish (P2-11: `GET /staff/orders*`, `pos-branch` kanali, o'z filiali) | ✓ | ✓ | ✓ | ✓ | ✓ |  |
| `orders.manage` | Buyurtma yaratish va holatini o'zgartirish | ✓ | ✓ | ✓ | ✓ |  |  |
| `orders.cancel` | Buyurtmani bekor qilish yoki rad etish | ✓ | ✓ |  |  |  |  |
| `orders.discount` | Chegirma berish (har qanday miqdorda). P3-37: kassir (`pos.take_payment`) bu ruxsatsiz ham filial sozlamasidagi `cashier_discount_max_percent` gacha (standart 10%) o'zi beradi, undan ko'pini va schyot chiqqandan keyingisini — menejer PIN tasdig'i bilan | ✓ | ✓ |  |  |  |  |
| `orders.void_item` | Taomni buyurtmadan o'chirish | ✓ | ✓ |  |  |  |  |
| `orders.assign_courier` | Kuryer biriktirish (`GET /couriers`, `POST /orders/{uuid}/assign-courier`) va biriktirilgan kuryer olib ketganini belgilash (`on_the_way`, P2-30) | ✓ | ✓ |  |  |  |  |
| `orders.refund` | Pulni qaytarish |  |  |  |  |  |  |
| `kitchen.manage` | Oshxona ekrani: taom qatorini "tayyor" deb belgilash va qaytarish, buyurtmani `accepted → preparing → ready` (P2-11); P2-30: tayyor bo'lgan buyurtmadan taomni qaytarish (`ready → preparing`, faqat `.../recall` orqali, kuryer biriktirilmaguncha) | ✓ | ✓ |  |  | ✓ |  |
| `deliveries.manage` | Yetkazib berish (kuryer) | ✓ |  |  |  |  | ✓ |
| `tables.manage` | Stollarni boshqarish: POS'da stol tanlash, ko'chirish (bitta taomni ham), birlashtirish; zal xaritasini (zal va stollarni yaratish, o'zgartirish, o'chirish) faqat ega va menejer o'zgartiradi — `tables.manage` + rol (P3 integratsiya tuzatishi) | ✓ | ✓ | ✓ | ✓ |  |  |
| `menu.view` | Menyuni ko'rish (P2-30: `GET /owner/products`, `GET /owner/categories` ham) | ✓ | ✓ | ✓ | ✓ | ✓ |  |
| `menu.manage` | Menyu va narxlarni tahrirlash (P2-30: `/owner/products*` ham) | ✓ |  |  |  |  |  |
| `stoplist.manage` | Stop-list (tugadi belgisi); P2-30: ro'yxatda kim qo'shgani (`created_by_name`) | ✓ | ✓ |  |  |  |  |
| `batches.manage` | Qozon qoldig'i: ochish, to'ldirish, yopish (P1-21, docs/MENU.md) | ✓ | ✓ |  |  | ✓ |  |
| `staff.view` | Xodimlarni ko'rish | ✓ | ✓ |  |  |  |  |
| `staff.manage` | Xodimlar va lavozimlarni boshqarish | ✓ |  |  |  |  |  |
| `staff.pin` | Xodim PIN kodini o'rnatish | ✓ | ✓ |  |  |  |  |
| `devices.view` | Qurilmalarni ko'rish | ✓ | ✓ |  |  |  |  |
| `devices.manage` | Qurilmalarni ulash va o'chirish | ✓ | ✓ |  |  |  |  |
| `reports.view` | Hisobotlar | ✓ | ✓ |  |  |  |  |
| `finance.view` | Moliyani ko'rish (P2-30: `GET /owner/finance` ham) | ✓ |  |  |  |  |  |
| `finance.manage` | Pul yechish va to'ldirish | ✓ |  |  |  |  |  |
| `settings.manage` | Restoran sozlamalari | ✓ |  |  |  |  |  |
| `zones.manage` | Yetkazib berish hududlari va narxlari (docs/ZONES.md) | ✓ |  |  |  |  |  |
| `branches.manage` | Filiallar: manzil, joylashuv, ish vaqti, ochiq/yopiq (P2-12; menejer — faqat o'z filiali) | ✓ | ✓ |  |  |  |  |
| `audit.view` | Harakatlar jurnali | ✓ |  |  |  |  |  |
| `permissions.manage` | Ruxsatlarni o'zgartirish | ✓ |  |  |  |  |  |
| `pos.open_shift` | Smenani ochish | ✓ | ✓ | ✓ |  |  |  |
| `pos.close_shift` | Smenani yopish | ✓ | ✓ | ✓ |  |  |  |
| `pos.cash_in_out` | Kassaga pul kiritish va chiqarish (P3-37: kassir ham, menejersiz; chiqim `cash_out_amount` dan oshsa egaga xabar) | ✓ | ✓ | ✓ |  |  |  |
| `pos.take_payment` | To'lov qabul qilish | ✓ | ✓ | ✓ |  |  |  |
| `pos.reprint_bill` | Schyotni qayta chiqarish ("NUSXA"; P3-37: kassir ham, menejersiz) | ✓ | ✓ | ✓ |  |  |  |
| `bookings.manage` | Bron daftari: taqvim, bron, oldindan buyurtma, avans olish, "Keldi" (P3-17: `/pos/bookings*`; avansni qaytarish — `pos.refund`, ushlab qolish — `orders.cancel` yoki menejer PIN tasdig'i) | ✓ | ✓ | ✓ |  |  |  |
| `customer_accounts.manage` | Nasiya hisoblari: ochish, limit, bloklash, qarzni tuzatish (P3-17); ko'rish va qarz to'lovini qabul qilish `pos.take_payment` bilan ham | ✓ | ✓ |  |  |  |  |
| `pos.refund` | Pulni qaytarish (P3-18: `POST /pos/refunds` — naqd, karta yoki QR to'lov, yopilgan smenaniki ham, qaytarish cheki bilan) va to'lov turini o'zgartirish (`POST /pos/payments/{uuid}/tender`); kassir menejer PIN tasdig'i bilan | ✓ | ✓ |  |  |  |  |
| `orders.transfer` | Ochiq stolni boshqa ofitsiantga berish (P6-24: `POST /pos/orders/{uuid}/transfer`); kassir va ofitsiant menejer PIN tasdig'i bilan; eski va yangi ofitsiantga xabar, audit | ✓ | ✓ |  |  |  |  |
| `hostess.manage` | Hostes stoli: kutish ro'yxati, stolning "tozalanmoqda" belgisi (P6-24, P6-26: `/pos/waitlist*`, `PUT /pos/tables/{id}/state`); stol broni `bookings.manage` bilan. Hostes roli ikkalasiga ham ega | ✓ | ✓ |  |  |  |  |
| `tips.manage` | Choy pulini sabab bilan tuzatish, umumiy choy pulini bo'lish va yopish (P6-22: `POST /owner/pos/tips/{uuid}/corrections`, `/owner/pos/tips/distributions*`, `POST /pos/tips/{uuid}/corrections`); kassir menejer PIN tasdig'i bilan | ✓ | ✓ |  |  |  |  |
| `vouchers.manage` | Sovg'a sertifikatini bloklash va blokdan chiqarish, to'liq telefon (P6-43: `POST /owner/pos/vouchers/{uuid}/block`, `.../unblock`); ro'yxat, hisobot va Excel `reports.view` bilan ham; sotish va ishlatish — `pos.take_payment` | ✓ | ✓ |  |  |  |  |
| `banquets.manage` | Tadbirlar (P6-51..P6-53): zalni band qilish, tadbirni o'zgartirish va ko'chirish, narxni muzlatish va (sabab bilan) muzlatishni bekor qilish, paketlar, qo'shimchalar, zal ijarasi va banket sozlamalari, to'lov jadvali; tadbirni o'qish `pos.take_payment` bilan ham (kassir jadvaldagi to'lovni oladi), hisobot `reports.view` | ✓ | ✓ |  |  |  |  |
| `costs.view` | Tannarx kartasi (A1): masalliq narxlari, retseptlar, taomlar foydasi va "Nima bo'lsa"ni ko'rish (`GET /owner/costing/*`, `POST /owner/costing/menu/what-if`), foyda hisoboti (`GET /owner/reports/profit`) va buxgalter Excel'idagi tannarx ustunlari. Standart bo'yicha faqat egada; ega menejerga bera oladi. Kassir, ofitsiant, oshpaz, hostes va kuryerga berilgan bo'lsa ham `/owner/costing/*` ochilmaydi (rol tekshiruvi: faqat ega va menejer), kassadagi PIN sessiyadan ham ochilmaydi | ✓ |  |  |  |  |  |
| `costs.manage` | Tannarx kartasi (A1): masalliq qo'shish va tahrirlash, narx qo'yish ("Bugungi bozor narxlari"), retseptni saqlash, o'chirish, nusxalash, osh me'yorlaridan olish (`/owner/costing/*` yozuvlari); o'qishni ham beradi. Standart bo'yicha faqat egada; ega menejerga bera oladi | ✓ |  |  |  |  |  |
| `stock.view` | Ombor daftari (A2): ombor qoldig'ini ko'rish — faqat miqdor (kg, dona), narx va summa hech qachon ko'rsatilmaydi. So'mdagi raqamlar (o'rtacha narx, kirim summasi) uchun `costs.view` va ega yoki menejer roli ham kerak. Standart bo'yicha ega va menejerda; ega istalgan xodim roliga (masalan, oshpazga) bera oladi | ✓ | ✓ |  |  |  |  |
| `stock.manage` | Ombor daftari (A2): omborga kirim qilish (bozorlikdan olib kelingan masalliq), kirimni bekor qilish. Standart bo'yicha ega va menejerda; ega istalgan xodim roliga bera oladi. Narxli kirim masalliq narxini ham yangilaydi (narxlar jurnalida manba `receipt`). A3: "kam qoldi" chegarasini qo'yish va hisobdan chiqarish ham shu ruxsat bilan | ✓ | ✓ |  |  |  |  |
| `stock.count` | Ombor nazorati (A3): "Omborni sanash" — sanoq ochish, miqdor yozish, tasdiqqa yuborish, o'z qoralamasini bekor qilish (`/owner/stock/counts*`). Faqat shu ruxsat bilan sanoq "ko'r": o'zi ochgan sanoqlargina ko'rinadi, daftardagi qoldiq, farq va so'm ko'rsatilmaydi. Standart bo'yicha ega va menejerda; ega istalgan xodim roliga bera oladi | ✓ | ✓ |  |  |  |  |
| `stock.adjust` | Ombor nazorati (A3): "Sanoqni tasdiqlash va tuzatish" — sanoqni qaytarish, tekshirish, tasdiqlash, farq hisoboti, hisobdan chiqarishni bekor qilish; sanashni ham beradi. Ega faqat **menejerga** bera oladi; tasdiqlash yo'llari ruxsatdan tashqari ega yoki menejer rolini ham talab qiladi. Menejer o'zi yuborgan sanoqni tasdiqlay olmaydi, ega tasdiqlay oladi | ✓ | ✓ |  |  |  |  |
| `courier_cash.manage` | Kuryerlar puli (Phase 7, K2): kassasiz pul qabul qilish va qaytarish, tuzatish, kamomadni yopish (`/dispatch/cash*`), limitdan oshirib berish (`override_limit`), "Yo'qoldi" (`result: lost`) va muammoning `cash_*` qarorlari; kassada esa `pos.cash_in_out`. Bu ruxsat egasi o'zi yetkazsa limit tekshirilmaydi. Ega istalgan xodim roliga bera oladi, **kuryerdan boshqa** | ✓ | ✓ |  |  |  |  |

**Do'kon bo'yicha o'zgartirish.** Ega `PUT /owner/permissions {role, permission, allowed: true|false|null}` yoki
panelda "Ruxsatlar" sahifasida menejer, kassir, ofitsiant, oshpaz va kuryer huquqlarini o'zgartira oladi (`null` —
standartga qaytarish). Ega huquqlari o'zgarmaydi. Quyidagilarni boshqa rolga berib bo'lmaydi: `orders.refund`,
`finance.manage`, `settings.manage`, `zones.manage`, `staff.manage`, `audit.view`, `permissions.manage`.
`stock.adjust` faqat menejer roliga beriladi, `courier_cash.manage` kuryer roliga berilmaydi.
`GET /owner/permissions` — joriy jadval va standartlar (javob shakli: [API.md](API.md), "Kassadagi chegirma va kassir
huquqlari (P3-37)"). P3-37 (egasining 24.10.2026 qarori): kassirning standart huquqlariga `pos.reprint_bill` va
`pos.cash_in_out` qo'shildi; qaytarish (`pos.refund`) va bekor qilish (`orders.cancel`) menejer PIN bilan qoladi. Bu endpointlar chaqiruvchining o'z do'koni uchun: do'konsiz
superadmin 403 (`data.reason = store_required`) oladi: do'kon ruxsatlarini egasi hamkor panelida boshqaradi.

**Hisobotlar.** `GET /owner/analytics` ega va menejer uchun, `reports.view` bilan (do'kon o'zgartirishlari hisobga
olinadi): menejerdan `reports.view` olib qo'yilsa, 403. Web panel hisobotlari (`/owner/reports/*`, P2-12) ham faqat
`reports.view` bilan; ega uni kassirga ham berishi mumkin (filialga biriktirilgan bo'lsa — faqat o'z filiali).

**Boshqaruv (P2-12, web panel).** Filiallar: ro'yxat — buyurtma, menyu, xodim yoki hisobot ruxsati bor xodim (filialga
biriktirilgan — o'z filiali); yaratish va o'chirish — `settings.manage` (ega); tahrirlash — `branches.manage` (ega,
menejer — o'z filiali). Xodimlar: `GET/POST /owner/staff`, `PATCH /owner/staff/{id}` —
`staff.view` va `StaffAccountService` qoidasi: ega hamma xodimni, menejer o'z filialidagi o'zidan past rollarni
(kassir, ofitsiant, oshpaz, kuryer) qo'shadi va tahrirlaydi; formadagi telefon kirish raqami bo'ladi (yuqorida, 1-bo'lim).
P2-33: ro'yxatni filialga biriktirilgan har kim (faqat menejer emas) o'z filiali va filialsiz xodimlar bilan ko'radi.
Ega `staff.view` ni kassir, ofitsiant, oshpaz yoki kuryerga bersa, ular menejeri ko'radigan ro'yxatni (menejerdan past
rollar) ko'radi, lekin rol bera olmaydi, qo'sha va tahrirlay olmaydi (`can_edit: false`). Rol berish faqat ega,
superadmin va menejerda (menejer — o'zidan past rollar).
Filialni o'chirish (P2-33): filialga xodim, bekor qilinmagan qurilma (terminal) yoki yetkazib berish hududi bog'langan
bo'lsa, rad etiladi (422 `branch_in_use`, `data`: `staff`, `devices`, `zones` soni) (`BranchService::referencesRefusal`).
Aks holda ularning `branch_id` si bo'shab, ular butun do'konga tegishli bo'lib qolardi (menejer hamma filialni ko'rardi).
Moliya tarixi — `finance.view`. Hududlar — `zones.manage`. To'liq xarita: [API.md](API.md), 12-bo'lim.

**Filial bo'yicha cheklov.** Filialga biriktirilgan xodim (ega bundan mustasno) faqat o'z filialidagi buyurtma, qurilma
va xodimlar bilan ishlaydi. Filialsiz xodim butun do'konda ishlaydi. Filialga ulangan terminaldagi PIN sessiyasi faqat
shu terminal filiali bilan ishlaydi (filialsiz xodim va ega ham): P2-11 da xodim buyurtmalari va oshxona ekranida,
P2-33 dan hamma endpointlarda (5-bo'lim).

**Kodda.** Huquq nomi Laravel Gate'ga ulangan: `$user->can('orders.cancel', $order)`, Blade `@can`, marshrutda
`->middleware('permission:devices.manage')`. Mavjud policy'lar ishlashda davom etadi; `OrderPolicy` va
`ProductPolicy` shu qatlam orqali ishlaydi (standart jadval bilan ega va menejer avvalgidek). Eski buyurtma API'si
(`/orders/*`) rolni ham tekshiradi (ega, menejer, kuryer) va o'zgarmagan; faqat kuryerlar (`GET /couriers`,
`POST /orders/{uuid}/assign-courier`) P2-30 dan `orders.assign_courier` ruxsati bilan (filialga biriktirilgan xodim —
o'z filiali va filialsiz kuryerlar). Menyu (`/owner/products*`, `GET /owner/categories`) — `menu.view`/`menu.manage`,
`GET /owner/finance` — `finance.view` (terminal PIN sessiyasidan emas); pul yechish va to'ldirish — avvalgidek ega. Kassir, ofitsiant va oshpaz (ega va menejer
ham) buyurtmalar bilan `/staff/orders*` va `/staff/kitchen/tickets` orqali ishlaydi (P2-11, [API.md](API.md) 9.1-bo'lim):
u yerda faqat ruxsatlar tekshiriladi. `OrderPolicy::changeStatus` ga oshxona yo'li qo'shilgan: `kitchen.manage` bilan
`accepted → preparing` va `preparing → ready` (oshpazda `orders.manage` yo'q). Yangi ruxsat qo'shilmagan.
P2-33: **yetkazish buyurtmasini `delivered` qilish** — faqat biriktirilgan kuryer (yoki uning o'rnidagi xodim) va
`orders.assign_courier` egasi (ega, menejer: kuryer o'rniga topshiradi). Kassir va ofitsiant (`orders.manage`) faqat
olib ketish va zal buyurtmasini topshiradi; yetkazish buyurtmasida 403.

**Ilova uchun.** `GET /me/permissions` → `{role, store_id, branch_id, branch_scoped, permissions[], device_uuid, timezone}`
(`timezone` — do'kon vaqt mintaqasi, `orders.view` yoki `reports.view` bor xodimga; boshqalarga `null`; P2-30).
Ilova faqat ishlaydigan tugmalarni ko'rsatadi; server baribir har bir amalni o'zi tekshiradi.

**Rolni o'zgartirish.** `PUT /owner/staff/{id}/role {role, branch_id?}` (faqat ega, `staff.manage`): menejer,
kassir, ofitsiant, oshpaz yoki kuryer. Ega o'z rolini va boshqa egani o'zgartira olmaydi. Panelda ham xuddi shunday:
"Xodimlar" ro'yxati `staff.view`, PIN tugmalari `staff.pin`, mavjud xodimning rolini o'zgartirish `staff.manage` bilan.

## 7. Harakatlar jurnali (audit log)

`audit_logs`: do'kon, filial, kim (foydalanuvchi va/yoki terminal), harakat, obyekt (tur va id), oldin/keyin (faqat
o'zgargan maydonlar), qo'shimcha ma'lumot (sabab va h.k.), IP, vaqt. IP faqat xodim yoki terminal harakatida
yoziladi (mijozning manzili saqlanmaydi) va faqat ega hamda superadminga ko'rsatiladi. Yoziladigan harakatlar:

| Harakat | Qachon |
|---|---|
| `order.cancelled`, `order.rejected` | buyurtma bekor qilinsa yoki rad etilsa (sabab bilan; mijoz va tizim ham) |
| `order.status_changed` | xodim buyurtma holatini o'zgartirsa |
| `order.refunded` | pul qaytarilsa |
| `product.price_changed` | variant narxi o'zgarsa (API, panel — hammasi) |
| `product.stock_changed` | ega variant qoldig'ini belgilasa, to'ldirsa yoki hisobni o'chirsa (`before`/`after`: `stock`, `null` — hisobsiz); sotuvlar yozilmaydi |
| `menu_import.applied` | menyu rasmdan kiritilsa: nechta taom qo'shildi (`created`), nechta narx yangilandi (`repriced`; `meta.prices` — qaysilari) |
| `stock_import.applied` | kirim qog'oz rasmidan kiritilsa: nechta qator, nechta yangi masalliq (`created`; `meta.new_ingredients` — nomlari), kirim `receipt_uuid`. Kirimning o'zi yonida `stock.received` |
| `staff.role_changed`, `staff.branch_changed` | xodim roli yoki filiali o'zgarsa |
| `staff.pin_set`, `staff.pin_changed`, `staff.pin_reset` | PIN qo'yilsa, almashtirilsa, o'chirilsa |
| `staff.session_started` | xodim terminalga PIN bilan kirsa |
| `pos.approval_granted`, `pos.approval_used` | P3-18: menejer terminalda PIN bilan bir martalik tasdiq bersa (kim tasdiqladi, kim so'radi, qaysi ruxsat; L to'lqini: `action` — ruxsat nomi chalg'itsa, aynan qaysi amal) va tasdiq ishlatilsa (`POST /pos/approvals`, 60 soniya, bitta ruxsat va bitta terminal; PIN bloklash qoidasi kirish bilan bir xil) |
| `pos.bills_created`, `pos.bill_printed`, `pos.bill_reprinted`, `pos.payment`, `pos.order_closed`, `pos.refund`, `pos.shift_opened`, `pos.shift_opening_corrected`, `pos.cash_movement`, `pos.shift_closed` | P3-18: schyot tuzish/bo'lish, chiqarish va nusxa, to'lov, buyurtmani yopish, qaytarish, smena ochish, boshlang'ich naqdni tuzatish (L to'lqini: eski va yangi summa), kassaga kirim/chiqim, Z (majburan yopish sababi bilan) |
| `staff.signed_in` | xodim hamkor paneli yoki xodim ilovasiga SMS kod bilan kirsa (`account = staff`; qurilma bilan); `via: review` bo'lsa — do'kon tekshiruvchisi doimiy kod bilan kirgan |
| `staff.login_phone_set`, `staff.login_phone_changed`, `staff.login_phone_cleared` | xodimning kirish raqami qo'yilsa, o'zgartirilsa yoki o'chirilsa (raqam niqoblangan; `via`: `sms`/`vouched`) |
| `permissions.changed` | do'kon ruxsatlari o'zgarsa |
| `device.pairing_code_created`, `device.paired`, `device.renamed`, `device.revoked` | terminal va qurilmalar |
| `delivery_zone.created`, `delivery_zone.updated`, `delivery_zone.deleted` | yetkazib berish hududi (panel yoki API; narx, filial, faollik; shakl o'zgarsa `polygon_changed`) (P2-12) |
| `delivery_tariff.saved`, `store.delivery_pricing_changed` | km bo'yicha yetkazish narxining yangi versiyasi (filial, raqamlar, `meta.version`); do'kon yetkazish narxi usuli ([ZONES.md](ZONES.md)) |
| `branch.created`, `branch.updated`, `branch.deleted` | filial API orqali yaratilsa, o'zgarsa yoki o'chirilsa (P2-12) |
| `branch.paused` | filialga pauza («Pauza») qo'yilsa yoki uning vaqti almashtirilsa: `until`, `reason` (`minutes`/`until_close`) (8-bosqich, H2) |
| `branch.pause_ended` | pauza tugasa: `end_reason` — `expired` (vaqti keldi, odam yozilmaydi), `resumed` (qo'lda ochildi), `status_changed` (filial holati qo'lda o'zgartirildi); `status` — filialda qolgan holat |
| `branch.alert_sms_changed` | filialning javobsiz buyurtma SMS'i yoqilsa yoki o'chirilsa (`sms_enabled`) |
| `branch.alert_phone_added`, `branch.alert_phone_removed` | SMS oladigan qo'shimcha raqam kod bilan tasdiqlanib qo'shilsa yoki o'chirilsa (`n` — nechanchi raqam, telefon niqoblangan) |
| `account.linked` | Telegram hisobi telefon bo'yicha boshqa hisobga birlashtirilsa |

Xodim PIN sessiyasi orqali qilingan har bir amalda terminal ham yoziladi. Jurnalga **hech qachon** PIN, parol, token,
kod, karta ma'lumoti yozilmaydi; telefon raqamlari niqoblanadi (`+99890*****67`), erkin matn ichida ham
(`App\Services\Audit\AuditRedactor`). Sarlavha nomlari (`Authorization`, `Cookie`, `X-Auth`, `sign`, `session`, `xsrf`), `Bearer`/Sanctum/JWT
ko'rinishidagi tokenlar va URL'dagi `token=`, `signature=` qiymatlari ham yashiriladi (Sentry skrubberi bilan bir xil ro'yxat).

P4-11: jurnal **o'zgarmaydi** — yozuvni yangilash yoki o'chirishni model ham, PostgreSQL trigger ham rad etadi
(faqat bog'langan foydalanuvchi, do'kon, filial yoki qurilma o'chirilganda havola `null` bo'ladi). Jamoaning har bir
admin harakati `admin.*` nomi bilan yoziladi (IP va brauzer bilan); butun platforma jurnali — `GET /admin/audit-logs`.

Ega jurnalni `GET /owner/audit-logs` (`audit.view`; filtrlar: `action` yoki `order.*`, `user_id`,
`device_uuid`, `branch_id`, `subject_type`, `subject_id`, `from`, `to`, `per_page`) va panelda "Harakatlar
jurnali" orqali ko'radi. RIZQIM jamoasining do'kon bo'yicha harakatlari (masalan, xodimni bloklash) egaga amal nomi, nima
o'zgargani bilan ko'rinadi, lekin bajaruvchi — `{id: null, name: "RIZQIM jamoasi", role: "platform"}`: jamoa a'zosining
ismi, IP manzili va ichki sababi/izohlari (`reason`, `note`, `email`, `session_id`...) ko'rsatilmaydi, `user_id` filtri
jamoa a'zosini topmaydi (review W3). Butun platforma jurnali va barcha qurilmalar Boshqaruv markazida (Harakatlar jurnali, POS va obunalar → Qurilmalar).

## 8. Panellar

Backend'da veb-panel yo'q (P4-33: eski Filament panellari olib tashlandi). Ega va xodimlar **hamkor panelida**
(`partner/web`, SMS kod bilan kirish, 1-bo'lim) ishlaydi: Xodimlar (rol, filial, kirish raqami, PIN, «Mening PIN
kodim»), Qurilmalar (ulash kodi, nomi, o'chirish), Ruxsatlar (ega o'zgartiradi, menejer faqat ko'radi), Harakatlar
jurnali (faqat ega). Hammasi chaqiruvchining do'koni bilan cheklangan, filial menejeri — o'z filiali bilan. RIZQIM
jamoasi **Boshqaruv markazida** (`platform/admin`, email + parol + 2FA: [API.md](API.md) «Admin API», [OPERATIONS.md](OPERATIONS.md),
10-bo'lim) ishlaydi.

2FA kaliti va zaxira kodlari `users.app_authentication_secret` (shifrlangan, `encrypted` cast) va
`users.app_authentication_recovery_codes` (bcrypt xeshlar ro'yxati, `encrypted:array`) ustunlarida, ilgari Filament
yozgan formatda: P4-33 dan oldin 2FA o'rnatgan a'zolar qayta o'rnatmaydi (`App\Models\User`, `TwoFactorService`).

## 9. Sozlamalar (.env)

| O'zgaruvchi | Standart | Ma'nosi |
|---|---|---|
| `SANCTUM_TOKEN_EXPIRATION` | 43200 | Mini App tokeni, daqiqa |
| `AUTH_ACCESS_TOKEN_TTL` | 15 | qurilma bilan kirgan ilovaning access tokeni, daqiqa |
| `AUTH_REFRESH_TOKEN_TTL_DAYS` | 30 | refresh token, kun |
| `AUTH_REFRESH_REPEAT_DAYS` | 3 | telefon ilovalari: javobi yo'qolgan refresh'ni eski token bilan necha kun ichida qaytarish mumkin (2-bo'lim; 0 — hamma uchun 30 soniya) |
| `AUTH_DEVICE_TOKEN_TTL_DAYS` | 365 | terminal tokeni, kun (0 — o'chirilguncha) |
| `AUTH_STAFF_SESSION_TTL` | 720 | xodim PIN sessiyasi, daqiqa |
| `AUTH_PAIRING_CODE_TTL` | 10 | ulash kodi, daqiqa |
| `AUTH_PIN_MAX_ATTEMPTS` | 5 | bloklashgacha noto'g'ri PIN soni |
| `AUTH_PIN_MAX_ATTEMPTS_PER_USER` | 10 | bitta xodim uchun barcha terminallarda jami noto'g'ri PIN soni |
| `AUTH_PIN_LOCKOUT_SECONDS` | 60 | birinchi bloklash, soniya (keyin ikki baravar) |
| `AUTH_PIN_FAILURE_WINDOW_SECONDS` | 3600 | noto'g'ri PIN qancha vaqt hisobda turadi (to'g'ri PIN uni o'chirmaydi) |
| `ACCOUNT_DELETION_ENABLED` | false | hisobni o'chirishni **so'rash** ochiqmi (`POST /me/deletion`, `…/code`); holatni ko'rish, bekor qilish va kunlik ish bunga qaramaydi (API.md, «Hisobni o'chirish») |
| `ACCOUNT_DELETION_MARKER_KEY` | bo'sh | o'chirilgan hisob belgilarining HMAC kaliti (kamida 32 belgi). Kalit yoqishdan **oldin** yoziladi va **hech qachon almashtirilmaydi** (OPERATIONS.md, 47-bo'lim) |
| `ACCOUNT_DELETION_WAIT_DAYS` | 14 | so'rovdan o'chirishgacha kutish, kun |
| `CUSTOMER_APP_ENABLED` | false | mijoz ilovasining yangi yo'llari (o'chiq: 403 `customer_app_off`) |
| `PHONE_LOGIN_SMS_TO_UNKNOWN_PHONES` | false | `POST /auth/phone/send-code` hisobi yo'q raqamga ham SMS yuboradimi. Yoqilmaydi: mijoz ilovasiga kerak emas, begona raqamlar byudjetini chetlab o'tadi |
| `SMS_OTP_ADDRESS_PER_MINUTE`, `_PER_HOUR`, `_PER_DAY` | 10, 60, 200 | kirmagan odamlarning kod so'rovi, bitta manzildan |
| `CUSTOMER_APP_UNKNOWN_SMS_PER_DAY`, `_PER_MINUTE`, `_PER_ADDRESS_PER_DAY`, `_PER_PHONE_PER_DAY` | 300, 10, 40, 5 | mijoz ilovasida hisobi yo'q raqamlarga SMS |
| `CUSTOMER_BOT_CODE_ENABLED` | true | mijoz ilovasining kirish kodi avval Telegram botdan (H3a); `false` — faqat SMS |

## Hisobni o'chirish va kirish (9-bosqich, C0-I1)

- Kutayotgan hisob kira oladi (Telegram ham, telefon ham); javobdagi `deletion` holatni aytadi (API.md, «Hisobni
  o'chirish»). So'rov paytida hisobning hamma sessiyasi, qurilmasi va push tokeni yopiladi, mijoz ilovasi uchun
  «tanish qurilma» yozuvlari ham unutiladi (`KnownDevices::forgetAll`): o'sha telefon keyingi kirishda yana «bu hisob
  siznikimi?» deb so'raladi.
- O'chirilgan hisob qatori (`users.erased_at`) uchun token ishlamaydi: token tekshiruvi (`AccessServiceProvider`) uni
  platforma hisobi va bloklangan hisob bilan bir qatorda rad etadi (401). Telegram orqali kirish o'chirilgan qatorni
  yangilamaydi: o'sha Telegram hisobi yangi, bo'sh qator oladi.
- **O'chirilgan hisobdan qolgan belgi** (qarz, naqd olib ketish taqiqi, bir martalik promokod ishlatilgani) telefon
  yoki Telegram ID isbotlangan har bir joyda yangi hisobga qaytadi (`ErasedAccountMarkers::applyTo`): mijoz ilovasida
  SMS bilan kirish va «meniki»; Mini App'da `POST /auth/telegram` (do'kon boti emas) va `POST /phone/verify-code`;
  botda o'z kontaktini ulashish; ilovada raqam almashtirish; `customer:change-phone`. Kalit o'rnatilmagan bo'lsa bu
  chaqiruvlar hech narsa qilmaydi. Qator qulf ostida qayta o'qiladi: shu lahzada o'chirilgan hisobga hech narsa yozilmaydi.
- **«Meniki emas» / «Telegram'ga kira olmayman»** ham belgi qoldiradi (`leaveForMovedProof`): eski hisobning amaldagi
  naqd taqiqi va promokod ishlatishlari raqam xeshi ostida yangi hisobga o'tadi, qarz esa eski, tirik hisobda qoladi.
  Eski hisob o'chirilishini kutayotgan bo'lsa, raqam xeshi so'rovda saqlanadi (`account_deletion_requests.phone_hmac`,
  so'rov tugaganda tozalanadi) va belgi o'chirish kunida shu kalit bilan yoziladi (PHASE9_PLAN.md, 3.1).
- **Kirish paytida hisob o'chib qolsa** (`CustomerSignIn::enter` qatorni qulf ostida qayta o'qiydi): `claim` 410
  `claim_expired`, `select-account` 422 `selection_invalid`; tanish qurilmadan `verify` — yangi bo'sh hisob.
- **Yangilash tokeni muddati tugab, ilova ikki marta so'rasa** qurilma «tanish» bo'lib qoladi; faqat takror ishlatilgan
  yoki muddatidan oldin bekor qilingan token qurilmani unuttiradi (`TokenController::refresh`).
- `POST /auth/logout` endi `auth:sanctum` guruhidan tashqarida (`AuthenticateOrRefreshToken`): access token bilan
  chaqirgan mavjud mijozlar uchun javob o'zgarmagan (`SignInAnswersUnchangedTest`: Mini App, hamkor veb, kuryer,
  hamkor ilova, kassa PIN sessiyasi; tokensiz 401).
- `customer_app.enabled` o'chiq turganda bitta javob o'zgargan: `POST /auth/phone/verify` da `account: staff` siz va
  `device` siz (mijozni telefon orqali ilovasiz kiritish) endi 422 `device_required`. Bizning hech bir mijoz dasturimiz
  bunday chaqirmaydi (Mini App Telegram bilan, hamkor veb va kuryer `account: staff` bilan kiradi).
