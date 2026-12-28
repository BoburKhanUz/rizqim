import type { CourierIssue, CourierIssueDecision, Delivery, DeliveryDecisionKind, DeliveryState } from '../api/dispatch';
import { isStaffApiError } from '../api/errors';
import { courierOnCancel, moneyOnCancel, paidWith, paymentOfOrder, type DeliveryChange, type MoneyOnCancel, type PaidWith } from '../orders/dispatch';
import { fillParams, localize, type Language, type Localized } from './localize';

// Phase 7 (K1): the words about couriers and deliveries the panel and the Mini App say alike, so a decision reads the same
// wherever a manager takes it. Plain words: they are read by whoever runs the restaurant that day. A state, a reason and a
// decision are called what the courier's own app calls them (courier/lib/src/features/*/l10n.dart), so both sides of a phone
// call mean the same thing.

type Text = Required<Localized>;

export const DELIVERY_STATE_LABELS: Record<DeliveryState, Text> = {
  offered: { uz: 'Kuryerga taklif qilindi', ru: 'Предложен курьеру', en: 'Offered to a courier' },
  accepted: { uz: 'Kuryer qabul qildi', ru: 'Курьер принял', en: 'Courier accepted' },
  picked_up: { uz: "Kuryer yo'lda", ru: 'Курьер в пути', en: 'Courier on the way' },
  at_customer: { uz: 'Kuryer mijoz oldida', ru: 'Курьер у клиента', en: 'Courier at the customer' },
  failed: { uz: "Yetkazib bo'lmadi", ru: 'Не удалось доставить', en: 'Could not deliver' },
  delivered: { uz: 'Yetkazildi', ru: 'Доставлен', en: 'Delivered' },
  canceled: { uz: 'Bekor qilindi', ru: 'Отменен', en: 'Cancelled' },
  released: { uz: 'Kuryersiz qoldi', ru: 'Остался без курьера', en: 'Left without a courier' },
};

const FAIL_REASONS: Record<NonNullable<Delivery['fail']>['reason'], Text> = {
  absent: { uz: "Mijoz yo'q yoki javob bermayapti", ru: 'Клиента нет или он не отвечает', en: 'Nobody there or no answer' },
  refused: { uz: 'Mijoz ovqatni olmadi', ru: 'Клиент не взял заказ', en: 'The customer refused the food' },
  wrong_address: { uz: "Manzil noto'g'ri yoki topilmadi", ru: 'Адрес неверный или не найден', en: 'The address is wrong or not found' },
};

const ISSUE_REASONS: Record<CourierIssue['reason'], { title: Text; text: Text }> = {
  too_old: {
    title: { uz: 'Kuryerning xabari juda kech keldi', ru: 'Сообщение курьера пришло слишком поздно', en: "The courier's message came too late" },
    text: {
      uz: "Kuryer internetsiz ishlagan va xabari vaqtida yetib kelmagan. Buyurtma mijozga borganini tekshiring.",
      ru: 'Курьер работал без интернета, и сообщение не дошло вовремя. Проверьте, получил ли клиент заказ.',
      en: 'The courier was offline and the message did not arrive in time. Check whether the customer got the order.',
    },
  },
  not_assigned: {
    title: { uz: 'Buyurtma bu kuryerda emas edi', ru: 'Заказ был уже не у этого курьера', en: 'The order was no longer with this courier' },
    text: {
      uz: "Buyurtma kuryerdan olingan, lekin u ishlashda davom etgan. Ovqatni kim topshirganini aniqlang.",
      ru: 'Заказ забрали у курьера, но он продолжил доставку. Выясните, кто отдал заказ клиенту.',
      en: 'The order was taken from the courier, who carried on with it. Find out who handed it over.',
    },
  },
  order_canceled: {
    title: { uz: 'Bekor qilingan buyurtma topshirilgan', ru: 'Отмененный заказ отдан клиенту', en: 'A cancelled order was handed over' },
    text: {
      uz: "Buyurtma bekor qilingan, lekin kuryer uni mijozga bergan. Olingan naqd pul nima bo'lganini belgilang.",
      ru: 'Заказ отменен, но курьер отдал его клиенту. Отметьте, что стало с полученными наличными.',
      en: 'The order was cancelled, but the courier handed it over. Say what became of the cash.',
    },
  },
  unpaid_online: {
    title: { uz: "To'lanmagan buyurtma topshirilgan", ru: 'Отдан неоплаченный заказ', en: 'An unpaid order was handed over' },
    text: {
      uz: "Mijoz onlayn to'lashi kerak edi, lekin pul kelmagan. Mijozga qo'ng'iroq qiling.",
      ru: 'Клиент должен был оплатить онлайн, но деньги не пришли. Позвоните клиенту.',
      en: 'The customer was to pay online, but no money came. Call the customer.',
    },
  },
  code_mismatch: {
    title: { uz: "Mijozning kodi to'g'ri kelmadi", ru: 'Код клиента не совпал', en: "The customer's code did not match" },
    text: {
      uz: "Kuryer kodni internetsiz kiritgan, keyin u noto'g'ri chiqqan. Mijoz ovqatni olganini tekshiring.",
      ru: 'Курьер ввел код без интернета, и он оказался неверным. Проверьте, получил ли клиент заказ.',
      en: 'The courier entered the code offline and it turned out wrong. Check whether the customer got the food.',
    },
  },
  // Wave K2: the courier's cash
  over_limit: {
    title: { uz: "Kuryer pulini to'lamasdan olib ketgan", ru: 'Курьер забрал заказ, не внеся деньги', en: 'The courier left without paying in first' },
    text: {
      uz: "Kuryer internetsiz ishlagan va naqd limitidan oshib ketgan. Buyurtma to'xtatilmaydi: pulni qaytganda oling.",
      ru: 'Курьер работал без интернета и превысил лимит наличных. Заказ не останавливается: примите деньги, когда он вернется.',
      en: 'The courier was offline and went above their cash limit. The order goes on: take the money when they are back.',
    },
  },
  cash_unsettled: {
    title: { uz: "Buyurtma puli nima bo'lgani noma'lum", ru: 'Неизвестно, что стало с деньгами за заказ', en: 'Nobody knows what became of the cash' },
    text: {
      uz: "Buyurtma kuryer ilovasi o'chiq paytda yakunlangan. Kuryerdan so'rang: pul undami yoki do'konga berganmi?",
      ru: 'Заказ завершился, пока приложение курьера было выключено. Спросите курьера: деньги у него или он их уже отдал?',
      en: 'The order ended while the courier app was off. Ask the courier: do they still have the cash, or did they hand it over?',
    },
  },
  lost_then_delivered: {
    title: { uz: "Yo'qolgan deb belgilangan buyurtma topshirilgan", ru: 'Заказ, отмеченный как потерянный, доставлен', en: 'An order marked as lost was delivered' },
    text: {
      uz: "Ovqat puli kuryer hisobiga yozilgan edi, keyin buyurtma mijozga topshirilgan. Kuryer hisobini tekshiring.",
      ru: 'Стоимость еды уже записана на счет курьера, а потом заказ доставили клиенту. Проверьте счет курьера.',
      en: "The food was already charged to the courier's account, and then the order was delivered. Check the account.",
    },
  },
};

const ISSUE_DECISIONS: Record<CourierIssueDecision, { label: Text; text: Text }> = {
  mark_delivered: {
    label: { uz: 'Yetkazildi deb belgilash', ru: 'Отметить доставленным', en: 'Mark as delivered' },
    text: { uz: 'Buyurtma yetkazilgan deb yopiladi.', ru: 'Заказ закроется как доставленный.', en: 'The order is closed as delivered.' },
  },
  dismiss: {
    label: { uz: "Hech narsa o'zgartirmaslik", ru: 'Ничего не менять', en: 'Change nothing' },
    text: { uz: "Muammo yopiladi, buyurtma hozirgi holida qoladi.", ru: 'Вопрос закроется, заказ останется как есть.', en: 'The issue is closed and the order stays as it is.' },
  },
  cash_kept: {
    label: { uz: "Pul do'konda qoldi", ru: 'Деньги остались в заведении', en: 'The store keeps the money' },
    text: { uz: "Mijoz ovqatni oldi va to'ladi: pul do'konda qoladi.", ru: 'Клиент взял заказ и заплатил: деньги остаются в заведении.', en: 'The customer took the food and paid: the store keeps the money.' },
  },
  cash_returned: {
    label: { uz: 'Pul mijozga qaytarildi', ru: 'Деньги вернули клиенту', en: 'The money went back to the customer' },
    text: { uz: 'Avval pulni mijozga bering, keyin belgilang.', ru: 'Сначала верните деньги клиенту, потом отметьте.', en: 'Give the money back first, then mark it.' },
  },
  cash_settled: {
    label: { uz: 'Pul masalasi hal qilingan', ru: 'С деньгами уже разобрались', en: 'The cash is already settled' },
    text: { uz: "Kuryer pulni tizimdan tashqarida bergan yoki qaytargan: hisobiga hech narsa yozilmaydi.", ru: 'Курьер отдал или вернул деньги вне системы: на его счет ничего не запишется.', en: 'The courier handed the money over or gave it back outside the system: nothing is written to their account.' },
  },
};

const DECISIONS: Record<DeliveryDecisionKind, { label: Text; title: Text }> = {
  reassign: {
    label: { uz: 'Boshqa kuryerga berish', ru: 'Отдать другому курьеру', en: 'Give to another courier' },
    title: { uz: '{{code}}: qaysi kuryerga beramiz?', ru: '{{code}}: какому курьеру отдать?', en: '{{code}}: which courier takes it?' },
  },
  pickup: {
    label: { uz: 'Kuryer olib ketdi', ru: 'Курьер забрал', en: 'Courier has picked it up' },
    title: { uz: '{{code}}: kuryer ovqatni olib ketdimi?', ru: '{{code}}: курьер забрал заказ?', en: '{{code}}: has the courier picked it up?' },
  },
  release: {
    label: { uz: 'Kuryerdan olish', ru: 'Забрать у курьера', en: 'Take from the courier' },
    title: { uz: '{{code}}: buyurtma kuryerdan olinsinmi?', ru: '{{code}}: забрать заказ у курьера?', en: '{{code}}: take the order from the courier?' },
  },
  confirm: {
    label: { uz: 'Kodsiz tasdiqlash', ru: 'Подтвердить без кода', en: 'Confirm without a code' },
    title: { uz: '{{code}}: mijoz ovqatni oldimi?', ru: '{{code}}: клиент получил заказ?', en: '{{code}}: did the customer get the food?' },
  },
  returned: {
    label: { uz: 'Ovqat qaytdi', ru: 'Еда вернулась', en: 'The food came back' },
    title: { uz: "{{code}}: ovqat do'konga qaytdimi?", ru: '{{code}}: еда вернулась в заведение?', en: '{{code}}: is the food back at the store?' },
  },
  retry: {
    label: { uz: 'Qayta olib borish', ru: 'Везти снова', en: 'Try the delivery again' },
    title: { uz: '{{code}}: kuryer mijozga yana borsinmi?', ru: '{{code}}: отправить курьера снова?', en: '{{code}}: send the courier again?' },
  },
  cancel: {
    label: { uz: 'Buyurtmani bekor qilish', ru: 'Отменить заказ', en: 'Cancel the order' },
    title: { uz: '{{code}}: buyurtma bekor qilinsinmi?', ru: '{{code}}: отменить заказ?', en: '{{code}}: cancel the order?' },
  },
};

const WORDS = {
  pickCourier: { uz: 'Kuryer tanlash', ru: 'Выбрать курьера', en: 'Choose a courier' },
  markDelivered: { uz: 'Topshirildi deb belgilash', ru: 'Отметить переданным', en: 'Mark as handed over' },

  reassignText: {
    uz: "Yangi kuryerga xabar boradi, buyurtma avvalgi kuryerdan olinadi.",
    ru: 'Новый курьер получит уведомление, у прежнего заказ заберется.',
    en: 'The new courier is told, and the order leaves the one before.',
  },
  assignText: { uz: 'Tanlangan kuryerga xabar boradi.', ru: 'Выбранный курьер получит уведомление.', en: 'The chosen courier is told.' },
  reassignAway: {
    uz: "Ovqat hozir kuryerda ({{name}}). Yangi kuryer uni shu kuryerdan olishi kerak: ikkalasiga qo'ng'iroq qiling.",
    ru: 'Еда сейчас у курьера ({{name}}). Новый курьер должен забрать ее у него: позвоните обоим.',
    en: 'The food is with the courier now ({{name}}). The new one has to take it from them: call both.',
  },
  pickupText: {
    uz: "Kuryer ovqatni olgan, lekin ilovada belgilamagan bo'lsa bosing. Mijoz buyurtmasini «yo'lda» deb ko'radi.",
    ru: 'Нажмите, если курьер забрал еду, но не отметил это в приложении. Клиент увидит, что заказ в пути.',
    en: 'Press if the courier took the food but did not mark it in the app. The customer sees the order on its way.',
  },
  releaseText: {
    uz: "Buyurtma kuryersiz qoladi va o'zi hech kimga o'tmaydi: keyin kuryerni o'zingiz tanlaysiz.",
    ru: 'Заказ останется без курьера и сам никому не перейдет: курьера потом выберете вы.',
    en: 'The order is left without a courier and goes to nobody by itself: you choose the next one.',
  },
  confirmText: {
    uz: "Buyurtma yetkazilgan deb yopiladi. Avval mijozga qo'ng'iroq qilib, ovqatni olganini so'rang.",
    ru: 'Заказ закроется как доставленный. Сначала позвоните клиенту и убедитесь, что он получил еду.',
    en: 'The order is closed as delivered. Call the customer first and make sure they got the food.',
  },
  returnedText: {
    uz: "Ovqatni qo'lingizga olgandan keyin bosing: kuryer bu ovqat uchun endi javob bermaydi.",
    ru: 'Нажмите, когда еда уже у вас: курьер больше за нее не отвечает.',
    en: 'Press once you have the food in hand: the courier no longer answers for it.',
  },
  returnedStillOpen: {
    uz: 'Buyurtma ochiq qoladi: keyin uni bekor qiling.',
    ru: 'Заказ останется открытым: потом отмените его.',
    en: 'The order stays open: cancel it afterwards.',
  },
  retryText: {
    uz: 'Shu kuryer shu ovqat bilan mijozga yana boradi.',
    ru: 'Тот же курьер снова поедет к клиенту с этим заказом.',
    en: 'The same courier goes to the customer again with this food.',
  },
  cancelText: {
    uz: 'Mijozga buyurtma bekor qilingani aytiladi. Buyurtmani qayta ochib bo\'lmaydi.',
    ru: 'Клиент узнает, что заказ отменен. Открыть заказ снова нельзя.',
    en: 'The customer is told the order is cancelled. It cannot be opened again.',
  },
  foodOut: {
    uz: "Ovqat kuryerda: u do'konga qaytarishi kerak. Ovqat kelgach «Ovqat qaytdi» tugmasini bosing.",
    ru: 'Еда у курьера: он должен вернуть ее в заведение. Когда еда придет, нажмите «Еда вернулась».',
    en: 'The food is with the courier, who has to bring it back. When it is here, press “The food came back”.',
  },

  moneyTitle: { uz: 'Mijozning puli', ru: 'Деньги клиента', en: "The customer's money" },
  moneyBack: {
    uz: "Mijoz {{amount}} to'lagan, bu pul unga qaytariladi. Pul do'konning o'z hisobiga tushgan bo'lsa, uni do'kon o'zi qaytaradi: bekor qilgandan keyin buyurtmada yozilgan bo'ladi.",
    ru: 'Клиент заплатил {{amount}}, эти деньги ему вернутся. Если оплата пришла на счет самого заведения, вернуть их должно заведение: после отмены это будет написано в заказе.',
    en: 'The customer paid {{amount}} and gets it back. If it came to the store’s own account, the store pays it back: the order says so after the cancellation.',
  },
  moneyBackByHand: {
    uz: "Mijoz {{amount}} naqd pulni do'konda to'lagan: bu pulni unga o'zingiz qaytarib berasiz.",
    ru: 'Клиент заплатил {{amount}} наличными в заведении: эти деньги вы возвращаете ему сами.',
    en: 'The customer paid {{amount}} in cash at the store: you give this money back yourselves.',
  },
  moneyBackToBalance: {
    uz: "Mijoz {{amount}} keshbek bilan to'lagan: u o'zi mijozning keshbek hisobiga qaytadi.",
    ru: 'Клиент заплатил {{amount}} кешбэком: он сам вернется на кешбэк-счет клиента.',
    en: 'The customer paid {{amount}} with cashback: it goes back to their cashback balance by itself.',
  },
  moneyCashNotTaken: {
    uz: "Mijoz hali to'lamagan: {{amount}} naqd olinmagan, qaytariladigan pul yo'q.",
    ru: 'Клиент еще не платил: наличные {{amount}} не получены, возвращать нечего.',
    en: 'The customer has not paid: the {{amount}} in cash was not taken, so there is nothing to give back.',
  },
  moneyNotPaidOnline: {
    uz: "Onlayn to'lov ({{amount}}) kelmagan: qaytariladigan pul yo'q.",
    ru: 'Онлайн-оплата ({{amount}}) не пришла: возвращать нечего.',
    en: 'The online payment ({{amount}}) never came, so there is nothing to give back.',
  },
  moneyCollect: {
    uz: 'Kuryer mijozdan {{amount}} naqd oladi.',
    ru: 'Курьер возьмет у клиента {{amount}} наличными.',
    en: 'The courier collects {{amount}} in cash from the customer.',
  },
  moneyCollected: {
    uz: "Kuryer mijozdan {{amount}} naqd olgan bo'lishi kerak: buni ham so'rang.",
    ru: 'Курьер должен был взять у клиента {{amount}} наличными: уточните и это.',
    en: 'The courier should have collected {{amount}} in cash: ask about that too.',
  },
  moneyPaid: {
    uz: "Mijoz {{amount}} to'lab bo'lgan, kuryer pul olmaydi.",
    ru: 'Клиент уже заплатил {{amount}}, курьер денег не берет.',
    en: 'The customer has already paid {{amount}}: the courier takes no money.',
  },
  moneyPaidCash: {
    uz: "Mijoz {{amount}} naqd pulni do'konda to'lab bo'lgan: kuryer pul olmaydi.",
    ru: 'Клиент уже заплатил {{amount}} наличными в заведении: курьер денег не берет.',
    en: 'The customer has already paid {{amount}} in cash at the store: the courier takes no money.',
  },
  moneyPaidKeshbek: {
    uz: "Mijoz {{amount}} keshbek bilan to'lagan: kuryer pul olmaydi.",
    ru: 'Клиент заплатил {{amount}} кешбэком: курьер денег не берет.',
    en: 'The customer paid {{amount}} with cashback: the courier takes no money.',
  },
  moneyUnpaidOnline: {
    uz: "Diqqat: mijoz onlayn to'lashi kerak edi, lekin {{amount}} hali kelmagan.",
    ru: 'Внимание: клиент должен был оплатить онлайн, но {{amount}} еще не пришли.',
    en: 'Careful: the customer was to pay online, but {{amount}} has not come yet.',
  },

  // Beside a delivery
  heldFood: { uz: 'Ovqat hali kuryerda', ru: 'Еда еще у курьера', en: 'The food is still with the courier' },
  heldSaysBack: {
    uz: 'Kuryer ovqatni qaytardim dedi: tekshirib, tasdiqlang',
    ru: 'Курьер говорит, что вернул еду: проверьте и подтвердите',
    en: 'The courier says the food is back: check and confirm',
  },
  foodBack: { uz: "Ovqat do'konda", ru: 'Еда в заведении', en: 'The food is at the store' },
  handoverPending: {
    uz: 'Yangi kuryer ovqatni hali olmadi',
    ru: 'Новый курьер еще не забрал еду',
    en: 'The new courier does not have the food yet',
  },
  unpaidOnline: { uz: "Onlayn to'lov kelmagan", ru: 'Онлайн-оплата не пришла', en: 'Not paid online' },
  disputed: { uz: 'Tekshirish kerak', ru: 'Нужно проверить', en: 'Needs checking' },
  farFromDropoff: { uz: 'Kuryer manzildan uzoqda belgilagan', ru: 'Курьер отметил вдали от адреса', en: 'Marked far from the address' },
  codeLocked: {
    uz: "Kod ko'p marta noto'g'ri kiritilgan: kuryer endi o'zi yopa olmaydi",
    ru: 'Код много раз введен неверно: сам курьер закрыть заказ уже не может',
    en: 'The code was wrong too many times: the courier cannot close it any more',
  },

  // Cancelling an order that has a courier
  cancelAsked: {
    uz: 'Kuryer bu buyurtmani olgan ({{name}}). Bekor qilsangiz, unga xabar boradi.',
    ru: 'Этот заказ уже у курьера в списке ({{name}}). После отмены он получит уведомление.',
    en: 'A courier has this order ({{name}}). They are told when you cancel.',
  },
  cancelHolds: {
    uz: 'Ovqat hozir kuryerda ({{name}}). Bekor qilsangiz, u ovqatni mijozga bermasdan qaytarishi kerak: unga qo\'ng\'iroq qiling.',
    ru: 'Еда сейчас у курьера ({{name}}). После отмены он должен вернуть ее, не отдавая клиенту: позвоните ему.',
    en: 'The food is with the courier now ({{name}}). After the cancellation they must bring it back, not hand it over: call them.',
  },
  lastContact: { uz: "Kuryer bilan oxirgi aloqa: {{n}} daqiqa oldin.", ru: 'Последняя связь с курьером: {{n}} мин назад.', en: 'Last contact with the courier: {{n}} min ago.' },
  someCourier: { uz: 'kuryer', ru: 'курьер', en: 'courier' },

  // A decision the server did not take
  changedTitle: { uz: "Buyurtma o'zgargan. Hech narsa qilinmadi, ma'lumot yangilandi.", ru: 'Заказ изменился. Ничего не сделано, данные обновлены.', en: 'The order has changed. Nothing was done, and what you see is up to date.' },
  changedState: { uz: 'Holati: «{{from}}» edi, endi «{{to}}».', ru: 'Состояние: было «{{from}}», стало «{{to}}».', en: 'State: it was “{{from}}”, now “{{to}}”.' },
  changedCourier: { uz: 'Kuryer: {{from}} edi, endi {{to}}.', ru: 'Курьер: был {{from}}, теперь {{to}}.', en: 'Courier: it was {{from}}, now {{to}}.' },
  changedReturned: { uz: "Ovqat do'konga qaytgan.", ru: 'Еда вернулась в заведение.', en: 'The food is back at the store.' },
  changedGone: { uz: 'Bu yetkazish endi ochiq emas.', ru: 'Эта доставка уже не открыта.', en: 'This delivery is no longer open.' },
  changedOther: { uz: "Kimdir u bilan nimadir qilgan: qayta ko'rib chiqing.", ru: 'Кто-то уже что-то с ним сделал: посмотрите еще раз.', en: 'Somebody has already done something with it: look again.' },
  nobody: { uz: "hech kim", ru: 'никто', en: 'nobody' },
  errUnanswered: {
    uz: "Javob kelmadi. Internetni tekshirib, yana bosing: ish ikki marta bajarilmaydi.",
    ru: 'Ответа нет. Проверьте интернет и нажмите еще раз: дважды это не выполнится.',
    en: 'No answer came. Check the internet and press again: it will not be done twice.',
  },
  errForbidden: { uz: "Bunga ruxsatingiz yo'q.", ru: 'У вас нет на это права.', en: 'You are not allowed to do this.' },
  errAppOff: { uz: "Kuryer ilovasi do'koningizda o'chirilgan.", ru: 'Приложение курьера в вашем заведении выключено.', en: 'The courier app is switched off for your store.' },
  errCourierUnavailable: {
    uz: "Bu kuryerga berib bo'lmaydi: u buyurtmani rad etgan yoki qo'lida buyurtma ko'p. Boshqasini tanlang.",
    ru: 'Этому курьеру отдать нельзя: он отказался от заказа или у него слишком много заказов. Выберите другого.',
    en: 'This courier cannot take it: they declined it or have too many orders. Choose another.',
  },
  errNotReady: { uz: 'Oshxona buyurtmani hali tayyorlamagan.', ru: 'Кухня еще не приготовила заказ.', en: 'The kitchen has not finished the order yet.' },
  errActiveDeliveries: {
    uz: "Kuryerda hali topshirilmagan buyurtma bor. Avval uni boshqa kuryerga bering yoki hal qiling.",
    ru: 'У курьера есть незавершенный заказ. Сначала отдайте его другому или решите вопрос.',
    en: 'The courier still has an order. Give it to another courier or settle it first.',
  },
  errAlreadyResolved: { uz: 'Buni boshqa xodim hal qilib bo\'lgan.', ru: 'Это уже решил другой сотрудник.', en: 'Somebody else has already settled this.' },
  errDecisionNotAllowed: { uz: "Buyurtma o'zgargan: bu qarorni endi berib bo'lmaydi. Boshqasini tanlang.", ru: 'Заказ изменился: такое решение уже невозможно. Выберите другое.', en: 'The order has changed and this decision is no longer possible. Choose another.' },
  errCodeRequired: {
    uz: "Bu buyurtmani o'zingiz olib boryapsiz. Mijozdan 4 xonali kodni so'rang va uni Mini App'dagi buyurtmada kiriting.",
    ru: 'Этот заказ везете вы сами. Попросите у клиента код из 4 цифр и введите его в заказе в Mini App.',
    en: 'You are the courier of this order. Ask the customer for the 4-digit code and enter it on the order in the Mini App.',
  },
  errOther: { uz: "Bajarib bo'lmadi. Yana urinib ko'ring.", ru: 'Не получилось. Попробуйте еще раз.', en: 'That did not work. Try again.' },
} satisfies Record<string, Text>;

export type DispatchWord = keyof typeof WORDS;

// Every text, for the test that reads them all
export const DISPATCH_TEXTS: Record<string, Text> = {
  ...WORDS,
  ...Object.fromEntries(Object.entries(DELIVERY_STATE_LABELS).map(([key, text]) => [`state.${key}`, text])),
  ...Object.fromEntries(Object.entries(FAIL_REASONS).map(([key, text]) => [`fail.${key}`, text])),
  ...Object.fromEntries([ISSUE_REASONS, ISSUE_DECISIONS, DECISIONS].flatMap((table, i) => Object.entries(table).flatMap(([key, texts]) => Object.entries(texts).map(([part, text]) => [`${i}.${key}.${part}`, text as Text])))),
};

export const dispatchText = (word: DispatchWord, language: Language | string, params?: Record<string, string | number>): string => fillParams(localize(WORDS[word], language), params);

export const deliveryStateLabel = (state: DeliveryState, language: Language | string): string => localize(DELIVERY_STATE_LABELS[state], language);
export const failReasonLabel = (reason: NonNullable<Delivery['fail']>['reason'], language: Language | string): string => localize(FAIL_REASONS[reason], language);
export const issueReasonText = (reason: CourierIssue['reason'], language: Language | string) => ({ title: localize(ISSUE_REASONS[reason].title, language), text: localize(ISSUE_REASONS[reason].text, language) });
export const issueDecisionText = (decision: CourierIssueDecision, language: Language | string) => ({ label: localize(ISSUE_DECISIONS[decision].label, language), text: localize(ISSUE_DECISIONS[decision].text, language) });

// --- A decision about a delivery ------------------------------------------------------------------------------------

export function deliveryDecisionLabel(kind: DeliveryDecisionKind, delivery: Pick<Delivery, 'state' | 'confirmation'>, language: Language | string): string {
  if (kind === 'reassign' && delivery.state === 'released') return dispatchText('pickCourier', language);
  if (kind === 'confirm' && delivery.confirmation !== 'code') return dispatchText('markDelivered', language);
  return localize(DECISIONS[kind].label, language);
}

export interface DecisionWords {
  title: string;
  // What happens, a sentence or two
  text: string[];
  // What happens to the customer's money (retry, cancel, confirm); null: the decision does not touch it
  money: string | null;
  // The button that does it
  label: string;
}

const MONEY_ON_CANCEL: Record<MoneyOnCancel['kind'], DispatchWord> = { back: 'moneyBack', back_by_hand: 'moneyBackByHand', back_to_balance: 'moneyBackToBalance', cash_not_taken: 'moneyCashNotTaken', not_paid_online: 'moneyNotPaidOnline' };

// The customer has paid already, seen from the door
const PAID: Record<PaidWith, DispatchWord> = { cash: 'moneyPaidCash', keshbek: 'moneyPaidKeshbek', online: 'moneyPaid' };

export const moneyOnCancelText = (money: MoneyOnCancel, language: Language | string, format: (amount: string) => string): string =>
  dispatchText(MONEY_ON_CANCEL[money.kind], language, { amount: format(money.amount) });

// What somebody reads before they cancel an order that has a courier (the board, the order screen): who has the food, and what
// happens to the customer's money. Everything comes from the order itself, so it is there at once and for everybody who may
// cancel; `delivery` (when it is read) knows better where the food is and when the courier was last heard of.
export function orderCancelWarning(
  order: Parameters<typeof paymentOfOrder>[0] & { status: string; type: string; courier: { name: string | null } | null },
  delivery: Delivery | undefined,
  language: Language | string,
  format: (amount: string) => string,
): { courier: string | null; money: string } {
  const where = courierOnCancel(order, delivery);
  const contact = delivery?.last_contact_s ?? null;
  const name = delivery?.courier?.name ?? order.courier?.name ?? dispatchText('someCourier', language);
  const said = where && [dispatchText(where === 'holds' ? 'cancelHolds' : 'cancelAsked', language, { name }), ...(contact === null ? [] : [dispatchText('lastContact', language, { n: Math.max(1, Math.round(contact / 60)) })])];
  return { courier: said && said.join(' '), money: moneyOnCancelText(moneyOnCancel({ payment: paymentOfOrder(order) }), language, format) };
}

// Everything a person reads before they press. `format` writes an amount the way the app does.
export function deliveryDecisionWords(
  kind: DeliveryDecisionKind,
  delivery: Delivery,
  language: Language | string,
  options: { format: (amount: string) => string; foodOut: boolean; money: MoneyOnCancel },
): DecisionWords {
  const say = (word: DispatchWord, params?: Record<string, string>) => dispatchText(word, language, params);
  const { payment, state } = delivery;
  const how = paidWith(payment.method);
  const amount = options.format(payment.paid || how !== 'cash' ? payment.total : payment.cash_to_collect);
  const name = delivery.courier?.name ?? say('someCourier');
  const atTheDoor = (cash: DispatchWord) => say(payment.paid ? PAID[how] : how === 'cash' ? cash : 'moneyUnpaidOnline', { amount });
  const away = state === 'picked_up' || state === 'at_customer' || state === 'failed';
  const words: Record<DeliveryDecisionKind, Pick<DecisionWords, 'text' | 'money'>> = {
    reassign: { text: [away ? say('reassignAway', { name }) : say(state === 'released' ? 'assignText' : 'reassignText')], money: null },
    pickup: { text: [say('pickupText')], money: null },
    release: { text: [say('releaseText')], money: null },
    confirm: { text: [say('confirmText')], money: atTheDoor('moneyCollected') },
    returned: { text: [say('returnedText'), ...(state === 'failed' ? [say('returnedStillOpen')] : [])], money: null },
    retry: { text: [say('retryText')], money: atTheDoor('moneyCollect') },
    cancel: { text: [say('cancelText'), ...(options.foodOut ? [say('foodOut')] : [])], money: moneyOnCancelText(options.money, language, options.format) },
  };
  return { ...words[kind], title: fillParams(localize(DECISIONS[kind].title, language), { code: delivery.order_code }), label: deliveryDecisionLabel(kind, delivery, language) };
}

// What is different now, after the server refused a decision made on an old screen
export function deliveryChangeTexts(changes: readonly DeliveryChange[], language: Language | string): string[] {
  const nobody = dispatchText('nobody', language);
  return changes.map((change) => {
    switch (change.kind) {
      case 'state':
        return dispatchText('changedState', language, { from: deliveryStateLabel(change.from, language), to: deliveryStateLabel(change.to, language) });
      case 'courier':
        return dispatchText('changedCourier', language, { from: change.from ?? nobody, to: change.to ?? nobody });
      case 'returned':
        return dispatchText('changedReturned', language);
      case 'gone':
        return dispatchText('changedGone', language);
      case 'other':
        return dispatchText('changedOther', language);
    }
  });
}

const REFUSALS: Record<string, DispatchWord> = {
  courier_app_off: 'errAppOff',
  confirmation_required: 'errCodeRequired',
  courier_unavailable: 'errCourierUnavailable',
  not_ready: 'errNotReady',
  active_deliveries: 'errActiveDeliveries',
  already_resolved: 'errAlreadyResolved',
  decision_not_allowed: 'errDecisionNotAllowed',
};

// A /dispatch refusal or failure in the person's language (the server's own words are Uzbek only)
export function dispatchErrorText(error: unknown, language: Language | string): string {
  if (!isStaffApiError(error)) return dispatchText('errUnanswered', language);
  const known = error.reason === undefined ? undefined : REFUSALS[error.reason];
  if (known) return dispatchText(known, language);
  if (error.status === 403) return dispatchText('errForbidden', language);
  if (error.status >= 500 || error.status === 429 || (error.status === 409 && error.reason === undefined)) return dispatchText('errUnanswered', language);
  return language === 'uz' && error.hasServerMessage ? error.message : dispatchText('errOther', language);
}
