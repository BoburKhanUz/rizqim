import type { CourierIssue, CourierIssueDecision, Delivery, DeliveryDecisionKind, DeliveryState, LiveCourier } from '../api/dispatch';
import { cashLimitRefusal, cashMaximum, type CashEntryType, type CashLimitRefusal } from '../api/courierCash';
import { isStaffApiError } from '../api/errors';
import { cashMoney } from '../format';
import { courierOnCancel, moneyOnCancel, paidWith, paymentOfOrder, type DeliveryChange, type MoneyOnCancel, type PaidWith } from '../orders/dispatch';
import { fillParams, isLanguage, localize, type Language, type Localized } from './localize';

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
      uz: "Kuryer naqd limitidan oshib ketgan. Buyurtma to'xtatilmaydi: pulni qaytganda oling.",
      ru: 'Курьер превысил лимит наличных. Заказ не останавливается: примите деньги, когда он вернется.',
      en: 'The courier went above their cash limit. The order goes on: take the money when they are back.',
    },
  },
  cash_unsettled: {
    title: { uz: "Buyurtma puli nima bo'lgani noma'lum", ru: 'Неизвестно, что стало с деньгами за заказ', en: 'Nobody knows what became of the cash' },
    text: {
      uz: "Kuryer ilovasi o'chiq paytda buyurtma yakunlangan yoki undan olingan. Kuryerdan so'rang: pul undami yoki restoranga berganmi?",
      ru: 'Пока приложение курьера было выключено, заказ завершился или его забрали у курьера. Спросите курьера: деньги у него или он их уже отдал?',
      en: 'While the courier app was off the order ended or was taken from the courier. Ask the courier: do they still have the cash, or did they hand it over?',
    },
  },
  lost_then_delivered: {
    title: { uz: "Yo'qolgan deb belgilangan buyurtma topshirilgan", ru: 'Заказ, отмеченный как потерянный, доставлен', en: 'An order marked as lost was delivered' },
    text: {
      uz: "Ovqat yo'qolgan deb belgilangan edi, keyin kuryer buyurtmani topshirdi. Kuryerdan so'rang: yo'qolgan ovqat topildimi yoki u boshqasini olib bordimi?",
      ru: 'Еду отметили как потерянную, а потом курьер доставил заказ. Спросите его: потерянная еда нашлась или он отвез другую?',
      en: 'The food was marked as lost, and then the courier delivered the order. Ask them: was the lost food found, or did they take another one?',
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
    // It puts the order's cash on the courier's account: the words must not sound as if the store had the money already
    label: { uz: 'Pul kuryerda: hisobiga yozish', ru: 'Деньги у курьера: записать на его счет', en: 'The courier has the money: put it on their account' },
    text: {
      uz: "Mijoz ovqatni oldi va to'ladi, pul hali kuryerda: kuryer restoranga qarz bo'ladi.",
      ru: 'Клиент взял заказ и заплатил, деньги пока у курьера: курьер будет должен заведению.',
      en: 'The customer took the food and paid, and the courier still has the money: the courier will owe it to the store.',
    },
  },
  cash_returned: {
    label: { uz: 'Pul mijozga qaytarildi', ru: 'Деньги вернули клиенту', en: 'The money went back to the customer' },
    text: { uz: 'Avval pulni mijozga bering, keyin belgilang.', ru: 'Сначала верните деньги клиенту, потом отметьте.', en: 'Give the money back first, then mark it.' },
  },
  cash_settled: {
    label: { uz: 'Kuryer pulni bergan', ru: 'Курьер уже отдал деньги', en: 'The courier has handed the money over' },
    text: {
      uz: "Kuryer pulni restoranga bergan yoki mijozga qaytargan: hisobiga hech narsa yozilmaydi.",
      ru: 'Курьер уже отдал деньги заведению или вернул клиенту: на его счет ничего не запишется.',
      en: 'The courier gave the money to the store or back to the customer: nothing is written to their account.',
    },
  },
};

// The same decision answers another question there: which food did the customer get?
const ANOTHER_FOOD: Text = { uz: 'Boshqa ovqat olib borgan', ru: 'Отвез другую еду', en: 'They took another food' };
const REASON_DECISIONS: { [reason in CourierIssue['reason']]?: { [decision in CourierIssueDecision]?: { label: Text; text: Text } } } = {
  lost_then_delivered: {
    dismiss: {
      label: { uz: "Yo'qolgan ovqat topilgan", ru: 'Потерянная еда нашлась', en: 'The lost food was found' },
      text: {
        uz: "Yo'qolgan ovqat uchun yozilgan qarz olib tashlangan: hisobda boshqa hech narsa o'zgarmaydi.",
        ru: 'Долг за потерянную еду уже снят: на счете больше ничего не изменится.',
        en: 'The debt for the lost food is already taken off: nothing else changes on the account.',
      },
    },
    cash_kept: {
      label: ANOTHER_FOOD,
      text: {
        uz: "Yo'qolgan ovqat puli uni yo'qotgan kuryerning qarziga qaytadi. Mijozning puli esa buyurtmani topshirgan kuryerda qoladi.",
        ru: 'Стоимость потерянной еды снова станет долгом того, кто ее потерял. Деньги клиента остаются у курьера, который доставил заказ.',
        en: "The worth of the lost food goes back to the debt of whoever lost it. The customer's money stays with the courier who delivered.",
      },
    },
    cash_returned: {
      label: ANOTHER_FOOD,
      text: {
        uz: "Yo'qolgan ovqat puli uni yo'qotgan kuryerning qarziga qaytadi. Mijozning puli qaytarilgan, u hech kimga yozilmaydi.",
        ru: 'Стоимость потерянной еды снова станет долгом того, кто ее потерял. Деньги клиенту вернули, их ни на кого не запишут.',
        en: "The worth of the lost food goes back to the debt of whoever lost it. The customer has their money back: it is on nobody's account.",
      },
    },
  },
};

// The lists of reasons, decisions and entry types grow on the server first (the contract's README, rule 16): one that this
// build does not know is shown in these words instead of breaking the screen
const UNKNOWN_ISSUE: { title: Text; text: Text } = {
  title: { uz: 'Kuryer ishida kelishmovchilik', ru: 'Расхождение в работе курьера', en: "Something in a courier's work does not match" },
  text: {
    uz: 'Buyurtmani tekshiring va kuryer bilan gaplashing.',
    ru: 'Проверьте заказ и поговорите с курьером.',
    en: 'Check the order and talk to the courier.',
  },
};
const UNKNOWN_DECISION: { label: Text; text: Text } = {
  label: { uz: 'Boshqa qaror', ru: 'Другое решение', en: 'Another decision' },
  text: {
    uz: 'Bu qarorni ilovaning yangi talqini tushuntiradi: sahifani yangilang.',
    ru: 'Это решение объяснит новая версия приложения: обновите страницу.',
    en: 'A newer version of the app explains this decision: reload the page.',
  },
};

// A line of a courier's cash account, said so that the store and the courier read the same
const CASH_ENTRY_TYPES: Record<CashEntryType, Text> = {
  collected: { uz: 'Mijozdan naqd olindi', ru: 'Получил наличные от клиента', en: 'Cash taken from the customer' },
  handover: { uz: "Kuryer pul to'ladi", ru: 'Курьер внес деньги', en: 'The courier paid money in' },
  payout: { uz: 'Kuryerga pul berildi', ru: 'Курьеру выдали деньги', en: 'Money paid to the courier' },
  fee_kept: { uz: 'Kuryerning yetkazish haqi', ru: 'Плата курьеру за доставку', en: "The courier's delivery pay" },
  goods_lost: { uz: "Ovqat yo'qoldi", ru: 'Еда пропала', en: 'The food was lost' },
  shortage: { uz: 'Qarzdan kechildi', ru: 'Долг прощен', en: 'Debt written off' },
  non_cash: { uz: "Naqd emas, o'tkazma ekan", ru: 'Оказалось, оплата переводом', en: 'It was paid by transfer' },
  adjustment: { uz: 'Hisob tuzatildi', ru: 'Исправление счета', en: 'The account was corrected' },
};
const UNKNOWN_ENTRY: Text = { uz: 'Boshqa yozuv', ru: 'Другая запись', en: 'Another entry' };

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
    title: { uz: "{{code}}: ovqat restoranga qaytdimi?", ru: '{{code}}: еда вернулась в заведение?', en: '{{code}}: is the food back at the store?' },
  },
  lost: {
    label: { uz: "Ovqat yo'qoldi", ru: 'Еда пропала', en: 'The food was lost' },
    title: { uz: "{{code}}: ovqat yo'qoldimi?", ru: '{{code}}: еда пропала?', en: '{{code}}: is the food lost?' },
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
  // Food that came back goes out again itself, and stock does not change by itself; only one that was lost is cooked again
  sendAgain: { uz: "Yana jo'natish", ru: 'Отправить снова', en: 'Send it out again' },
  sendAgainBack: {
    uz: "Ovqat restoranga qaytgan, o'shaning o'zi yana jo'natiladi. O'rniga yangisi pishirilgan bo'lsa, eskisini ombor sahifasida qo'lda hisobdan chiqaring.",
    ru: 'Еда вернулась в заведение, снова поедет она же. Если вместо нее приготовили новую, старую спишите вручную на странице склада.',
    en: 'The food came back to the store, and the same food goes out again. If a new one was cooked instead, write the old one off by hand on the stock page.',
  },
  sendAgainLost: {
    uz: "Ovqat yo'qolgan, u qayta tayyorlanadi: kuryer yangi ovqatni restorandan oladi.",
    ru: 'Еда пропала, ее готовят заново: курьер заберет новую еду в заведении.',
    en: 'The food was lost, so it is cooked again: the courier takes the new food at the store.',
  },
  sendAgainWho: {
    uz: "Kuryerni tanlang, avvalgisi ham bo'ladi.",
    ru: 'Выберите курьера, можно и прежнего.',
    en: 'Choose a courier, the one before may go too.',
  },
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
    uz: "Buyurtma ochiq qoladi: uni yana jo'natish yoki bekor qilish mumkin.",
    ru: 'Заказ останется открытым: его можно отправить снова или отменить.',
    en: 'The order stays open: it can go out again or be cancelled.',
  },
  lostStillOpen: {
    uz: 'Buyurtma ochiq qoladi: keyin uni bekor qiling.',
    ru: 'Заказ останется открытым: потом отмените его.',
    en: 'The order stays open: cancel it afterwards.',
  },
  lostText: {
    uz: "Ovqat restoranga qaytmaydi, deb belgilanadi. Buni keyin o'zgartirib bo'lmaydi.",
    ru: 'Будет отмечено, что еда в заведение не вернется. Изменить это потом нельзя.',
    en: 'The food is marked as not coming back. This cannot be changed later.',
  },
  lostCash: {
    uz: "Buyurtma naqd edi: ovqat puli kuryer hisobiga qarz bo'lib yoziladi. Oldindan to'lagan bo'lsa, bu pul qaytarilmaydi.",
    ru: 'Заказ был за наличные: стоимость еды запишется в долг курьеру. Если он заплатил заранее, эти деньги не возвращаются.',
    en: "It was a cash order: the food goes on the courier's account as a debt. If they paid in beforehand, that money is not given back.",
  },
  lostPaid: {
    uz: 'Kuryer mijozdan pul olmasdi: undan hech narsa undirilmaydi.',
    ru: 'Курьер не должен был брать деньги у клиента: с него ничего не удержится.',
    en: 'The courier had no cash to collect: nothing is charged to them.',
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
    uz: "Ovqat kuryerda: u restoranga qaytarishi kerak. Ovqat kelgach «Ovqat qaytdi» tugmasini bosing.",
    ru: 'Еда у курьера: он должен вернуть ее в заведение. Когда еда придет, нажмите «Еда вернулась».',
    en: 'The food is with the courier, who has to bring it back. When it is here, press “The food came back”.',
  },

  moneyTitle: { uz: 'Mijozning puli', ru: 'Деньги клиента', en: "The customer's money" },
  moneyBack: {
    uz: "Mijoz {{amount}} to'lagan, bu pul unga qaytariladi. Pul restoranning o'z hisobiga tushgan bo'lsa, uni restoran o'zi qaytaradi: bekor qilgandan keyin buyurtmada yozilgan bo'ladi.",
    ru: 'Клиент заплатил {{amount}}, эти деньги ему вернутся. Если оплата пришла на счет самого заведения, вернуть их должно заведение: после отмены это будет написано в заказе.',
    en: 'The customer paid {{amount}} and gets it back. If it came to the store’s own account, the store pays it back: the order says so after the cancellation.',
  },
  moneyBackByHand: {
    uz: "Mijoz {{amount}} naqd pulni restoranda to'lagan: bu pulni unga o'zingiz qaytarib berasiz.",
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
    uz: "Mijoz {{amount}} naqd pulni restoranda to'lab bo'lgan: kuryer pul olmaydi.",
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
  foodBack: { uz: "Ovqat restoranda", ru: 'Еда в заведении', en: 'The food is at the store' },
  foodLost: { uz: "Ovqat yo'qolgan", ru: 'Еда пропала', en: 'The food was lost' },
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
  // Wave K3: the couriers' list of a store that follows its couriers
  contactOnline: { uz: 'Aloqada', ru: 'На связи', en: 'In contact' },
  contactLost: { uz: "Aloqa yo'q", ru: 'Нет связи', en: 'Out of contact' },
  seenNow: { uz: 'Oxirgi aloqa: hozirgina', ru: 'Последняя связь: только что', en: 'Last contact: just now' },
  seenMinutes: { uz: 'Oxirgi aloqa: {{n}} daqiqa oldin', ru: 'Последняя связь: {{n}} мин назад', en: 'Last contact: {{n}} min ago' },
  seenHours: { uz: 'Oxirgi aloqa: {{n}} soat oldin', ru: 'Последняя связь: {{n}} ч назад', en: 'Last contact: {{n}} h ago' },
  mockLocation: { uz: 'Soxta joylashuv yoqilgan', ru: 'Включена подмена местоположения', en: 'Fake location is on' },
  mockLocationHint: {
    uz: "Kuryerning joyi xaritada ko'rinmaydi. Telefonidagi soxta joylashuvni o'chirishini so'rang.",
    ru: 'Место курьера на карте не показывается. Попросите его выключить подмену местоположения в телефоне.',
    en: "The courier's place is not shown on the map. Ask them to turn the fake location off on their phone.",
  },
  mapTitle: { uz: 'Kuryerlar xaritada', ru: 'Курьеры на карте', en: 'Couriers on the map' },
  mapZoomIn: { uz: 'Kattalashtirish', ru: 'Приблизить', en: 'Zoom in' },
  mapZoomOut: { uz: 'Kichiklashtirish', ru: 'Отдалить', en: 'Zoom out' },
  someCourier: { uz: 'kuryer', ru: 'курьер', en: 'courier' },

  // A decision the server did not take
  changedTitle: { uz: "Buyurtma o'zgargan. Hech narsa qilinmadi, ma'lumot yangilandi.", ru: 'Заказ изменился. Ничего не сделано, данные обновлены.', en: 'The order has changed. Nothing was done, and what you see is up to date.' },
  changedState: { uz: 'Holati: «{{from}}» edi, endi «{{to}}».', ru: 'Состояние: было «{{from}}», стало «{{to}}».', en: 'State: it was “{{from}}”, now “{{to}}”.' },
  changedCourier: { uz: 'Kuryer: {{from}} edi, endi {{to}}.', ru: 'Курьер: был {{from}}, теперь {{to}}.', en: 'Courier: it was {{from}}, now {{to}}.' },
  changedReturned: { uz: "Ovqat restoranga qaytgan.", ru: 'Еда вернулась в заведение.', en: 'The food is back at the store.' },
  changedLost: { uz: "Ovqat yo'qolgan deb belgilangan.", ru: 'Еда отмечена как пропавшая.', en: 'The food was marked as lost.' },
  changedGone: { uz: 'Bu yetkazish endi ochiq emas.', ru: 'Эта доставка уже не открыта.', en: 'This delivery is no longer open.' },
  changedOther: { uz: "Kimdir u bilan nimadir qilgan: qayta ko'rib chiqing.", ru: 'Кто-то уже что-то с ним сделал: посмотрите еще раз.', en: 'Somebody has already done something with it: look again.' },
  nobody: { uz: "hech kim", ru: 'никто', en: 'nobody' },
  errUnanswered: {
    uz: "Javob kelmadi. Internetni tekshirib, yana bosing: ish ikki marta bajarilmaydi.",
    ru: 'Ответа нет. Проверьте интернет и нажмите еще раз: дважды это не выполнится.',
    en: 'No answer came. Check the internet and press again: it will not be done twice.',
  },
  errForbidden: { uz: "Bunga ruxsatingiz yo'q.", ru: 'У вас нет на это права.', en: 'You are not allowed to do this.' },
  errAppOff: { uz: "Kuryer ilovasi restoraningizda o'chirilgan.", ru: 'Приложение курьера в вашем заведении выключено.', en: 'The courier app is switched off for your store.' },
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
  // Wave K2: the couriers' cash
  errCashLimit: {
    uz: "Kuryer avval {{amount}} to'lashi kerak. Pulni oling, keyin ovqatni bering.",
    ru: 'Курьер сначала должен внести {{amount}}. Примите деньги, потом отдайте еду.',
    en: 'The courier has to pay in {{amount}} first. Take the money, then hand the food over.',
  },
  errCashLimitAssign: {
    uz: "Kuryer avval {{amount}} to'lashi kerak, buyurtma esa hali unga biriktirilmagan. Tartibi: kuryerni tanlang, pulni oling, keyin yo'lga chiqaring.",
    ru: 'Курьер сначала должен внести {{amount}}, а заказ ему еще не назначен. По порядку: выберите курьера, примите деньги, потом отправьте заказ.',
    en: 'The courier has to pay in {{amount}} first, and the order is not theirs yet. In this order: choose the courier, take the money, then send it out.',
  },
  errOwnCashLimit: {
    uz: "Avval restoranga {{amount}} to'lang, keyin buyurtmani olib ketasiz.",
    ru: 'Сначала внесите в заведение {{amount}}, потом забирайте заказ.',
    en: 'Pay {{amount}} in at the store first, then take the order.',
  },
  errOwnCashLimitAssign: {
    uz: "Bu buyurtma hali sizga biriktirilmagan. Restorandan uni sizga berishni so'rang, keyin {{amount}} to'lab olib ketasiz.",
    ru: 'Этот заказ вам еще не назначен. Попросите заведение отдать его вам, потом внесите {{amount}} и забирайте.',
    en: 'This order is not yours yet. Ask the store to give it to you, then pay in {{amount}} and take it.',
  },
  errCashBusy: {
    uz: "Kuryer hisobida hozir boshqa ish bajarilyapti. Hech narsa yozilmadi: biroz kutib, yana bosing.",
    ru: 'Со счетом курьера сейчас работают. Ничего не записано: подождите немного и нажмите еще раз.',
    en: "Somebody is working with the courier's account right now. Nothing was written: wait a moment and press again.",
  },
  errExceedsDue: {
    uz: "Kuryerdan buncha pul olinmaydi: eng ko'pi {{amount}}.",
    ru: 'Столько с курьера не причитается: самое большее {{amount}}.',
    en: 'The courier does not owe that much: {{amount}} at most.',
  },
  errExceedsCredit: {
    uz: "Kuryerga buncha pul berib bo'lmaydi: eng ko'pi {{amount}}.",
    ru: 'Столько курьеру выдать нельзя: самое большее {{amount}}.',
    en: 'You cannot give the courier that much: {{amount}} at most.',
  },
  errExceedsBalance: {
    uz: "Bu kuryerning qarzidan ko'p: eng ko'pi {{amount}}.",
    ru: 'Это больше долга курьера: самое большее {{amount}}.',
    en: 'That is more than the courier owes: {{amount}} at most.',
  },
  errNothingToHandOver: { uz: "Kuryerdan olinadigan pul yo'q.", ru: 'Курьеру нечего сдавать.', en: 'The courier has nothing to pay in.' },
  errSelfReceive: { uz: "O'z pulingizni o'zingiz qabul qila olmaysiz: buni boshqa xodim qilsin.", ru: 'Свои деньги принять у себя нельзя: пусть это сделает другой сотрудник.', en: 'You cannot take your own money: somebody else has to.' },
  errNotCollected: { uz: 'Bu buyurtma puli kuryer hisobiga yozilmagan.', ru: 'Деньги за этот заказ на счет курьера не записаны.', en: "The cash of this order is not on the courier's account." },
  errAlreadyReversed: { uz: 'Bu buyurtma puli kuryer hisobidan allaqachon chiqarilgan.', ru: 'Деньги за этот заказ уже сняты со счета курьера.', en: "The cash of this order is off the courier's account already." },
  errAlreadyCharged: { uz: 'Bu buyurtma uchun kuryerga qarz allaqachon yozilgan.', ru: 'За этот заказ долг курьеру уже записан.', en: 'The courier has been charged for this order already.' },
  errCashOff: { uz: "Restoraningizda kuryerlar puli bu yerda yuritilmaydi.", ru: 'Деньги курьеров в вашем заведении здесь не ведутся.', en: "Your store does not keep the couriers' cash here." },
  errCashUnanswered: {
    uz: "Oldingi amalga javob kelmagan: avval shuni oxiriga yetkazing.",
    ru: 'На прошлое действие нет ответа: сначала завершите его.',
    en: 'The last action has not been answered: finish that one first.',
  },
  errOther: { uz: "Bajarib bo'lmadi. Yana urinib ko'ring.", ru: 'Не получилось. Попробуйте еще раз.', en: 'That did not work. Try again.' },
} satisfies Record<string, Text>;

export type DispatchWord = keyof typeof WORDS;

// Every text, for the test that reads them all
export const DISPATCH_TEXTS: Record<string, Text> = {
  ...WORDS,
  ...Object.fromEntries(Object.entries(DELIVERY_STATE_LABELS).map(([key, text]) => [`state.${key}`, text])),
  ...Object.fromEntries(Object.entries(FAIL_REASONS).map(([key, text]) => [`fail.${key}`, text])),
  ...Object.fromEntries(Object.entries({ ...CASH_ENTRY_TYPES, unknown: UNKNOWN_ENTRY }).map(([key, text]) => [`entry.${key}`, text])),
  ...Object.fromEntries([{ ...ISSUE_REASONS, unknown: UNKNOWN_ISSUE }, { ...ISSUE_DECISIONS, unknown: UNKNOWN_DECISION }, DECISIONS].flatMap((table, i) => Object.entries(table).flatMap(([key, texts]) => Object.entries(texts).map(([part, text]) => [`${i}.${key}.${part}`, text as Text])))),
};

export const dispatchText = (word: DispatchWord, language: Language | string, params?: Record<string, string | number>): string => fillParams(localize(WORDS[word], language), params);

export interface CourierContact {
  online: boolean;
  label: string;
  /** When the phone was last heard; null: nobody knows. */
  seen: string | null;
  /** The phone sends made-up places. A mark for the manager to ask about, no judgement. */
  mock: string | null;
}

// Whether a courier on shift can be reached, as the server judged it (its limits differ with and without an order in hand).
// Null where nothing is known: off shift, signed out (`needs_reassign`: `online` is false then without any tracking), or a
// store that does not follow its couriers, whose list looks as before K3.
export function courierContact(courier: LiveCourier, language: Language | string): CourierContact | null {
  const { on_shift, online, last_seen_s: seen } = courier;
  const mock = courier.mock_location === true;
  if (!on_shift || courier.needs_reassign || (seen === null && !mock)) return null;
  const minutes = seen === null ? null : Math.floor(Math.max(0, seen) / 60);
  return {
    online,
    label: dispatchText(online ? 'contactOnline' : 'contactLost', language),
    seen: minutes === null ? null : minutes === 0 ? dispatchText('seenNow', language) : minutes < 60 ? dispatchText('seenMinutes', language, { n: minutes }) : dispatchText('seenHours', language, { n: Math.floor(minutes / 60) }),
    mock: mock ? dispatchText('mockLocation', language) : null,
  };
}

export const deliveryStateLabel = (state: DeliveryState, language: Language | string): string => localize(DELIVERY_STATE_LABELS[state], language);
export const failReasonLabel = (reason: NonNullable<Delivery['fail']>['reason'], language: Language | string): string => localize(FAIL_REASONS[reason], language);

// A value the server knows and this build may not
const lookUp = <T>(table: Record<string, T>, key: string, unknown: T): T => (Object.hasOwn(table, key) ? table[key]! : unknown);

export const isKnownIssueDecision = (decision: string): decision is CourierIssueDecision => Object.hasOwn(ISSUE_DECISIONS, decision);
export function issueReasonText(reason: CourierIssue['reason'], language: Language | string) {
  const { title, text } = lookUp(ISSUE_REASONS, reason, UNKNOWN_ISSUE);
  return { title: localize(title, language), text: localize(text, language) };
}
// `reason`: the issue's, where the screen knows it (REASON_DECISIONS)
export function issueDecisionText(decision: CourierIssueDecision, language: Language | string, reason?: CourierIssue['reason']) {
  const { label, text } = lookUp({ ...ISSUE_DECISIONS, ...(reason && Object.hasOwn(REASON_DECISIONS, reason) ? REASON_DECISIONS[reason] : {}) }, decision, UNKNOWN_DECISION);
  return { label: localize(label, language), text: localize(text, language) };
}
export const cashEntryLabel = (type: CashEntryType, language: Language | string): string => localize(lookUp(CASH_ENTRY_TYPES, type, UNKNOWN_ENTRY), language);

// --- A decision about a delivery ------------------------------------------------------------------------------------

// The food was lost or came back: the order goes out again from the store (getDeliveryDecisions)
const nextFood = ({ state, times }: Pick<Delivery, 'state'> & Partial<Pick<Delivery, 'times'>>): boolean => state === 'failed' && !!times?.returned_at;

export function deliveryDecisionLabel(kind: DeliveryDecisionKind, delivery: Pick<Delivery, 'state' | 'confirmation'> & Partial<Pick<Delivery, 'times'>>, language: Language | string): string {
  if (kind === 'reassign' && nextFood(delivery)) return dispatchText('sendAgain', language);
  if (kind === 'reassign' && delivery.state === 'released') return dispatchText('pickCourier', language);
  if (kind === 'confirm' && delivery.confirmation !== 'code') return dispatchText('markDelivered', language);
  return localize(DECISIONS[kind].label, language);
}

export interface DecisionWords {
  title: string;
  // What happens, a sentence or two
  text: string[];
  // What happens to the money: the customer's (retry, cancel, confirm) or the courier's (lost); null: the decision does not touch it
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
    reassign: { text: nextFood(delivery) ? [say(delivery.food_lost_at ? 'sendAgainLost' : 'sendAgainBack'), say('sendAgainWho')] : [away ? say('reassignAway', { name }) : say(state === 'released' ? 'assignText' : 'reassignText')], money: null },
    pickup: { text: [say('pickupText')], money: null },
    release: { text: [say('releaseText')], money: null },
    confirm: { text: [say('confirmText')], money: atTheDoor('moneyCollected') },
    returned: { text: [say('returnedText'), ...(state === 'failed' ? [say('returnedStillOpen')] : [])], money: null },
    lost: { text: [say('lostText'), ...(state === 'failed' ? [say('lostStillOpen')] : [])], money: say(!payment.paid && how === 'cash' ? 'lostCash' : 'lostPaid') },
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
      case 'lost':
        return dispatchText('changedLost', language);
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
  // K2
  busy: 'errCashBusy',
  exceeds_due: 'errExceedsDue',
  exceeds_credit: 'errExceedsCredit',
  exceeds_balance: 'errExceedsBalance',
  nothing_to_hand_over: 'errNothingToHandOver',
  self_receive: 'errSelfReceive',
  not_collected: 'errNotCollected',
  already_reversed: 'errAlreadyReversed',
  already_charged: 'errAlreadyCharged',
  not_implemented: 'errCashOff',
};

const moneyIn = (language: Language | string) => (amount: string) => cashMoney(amount, isLanguage(language) ? language : 'uz');

// 409 `cash_limit` in plain words: to the staff, or (`own`) to the courier who pressed
export function cashLimitText({ due, assignFirst }: CashLimitRefusal, language: Language | string, own = false): string {
  const word = own ? (assignFirst ? 'errOwnCashLimitAssign' : 'errOwnCashLimit') : assignFirst ? 'errCashLimitAssign' : 'errCashLimit';
  return dispatchText(word, language, { amount: moneyIn(language)(due) });
}

// A /dispatch refusal or failure in the person's language (the server's own words are Uzbek only)
export function dispatchErrorText(error: unknown, language: Language | string): string {
  if (error instanceof Error && error.name === 'CashMoveUnansweredError') return dispatchText('errCashUnanswered', language);
  if (!isStaffApiError(error)) return dispatchText('errUnanswered', language);
  const limit = cashLimitRefusal(error);
  if (limit) return cashLimitText(limit, language);
  const known = error.reason === undefined ? undefined : REFUSALS[error.reason];
  // The words with a maximum need one; without it (an older or newer server) its own message says the rest
  const maximum = cashMaximum(error);
  if (known && (maximum !== null || !known.startsWith('errExceeds'))) return dispatchText(known, language, { amount: moneyIn(language)(maximum ?? '0') });
  if (error.status === 403) return dispatchText('errForbidden', language);
  if (error.status >= 500 || error.status === 429 || (error.status === 409 && error.reason === undefined)) return dispatchText('errUnanswered', language);
  return language === 'uz' && error.hasServerMessage ? error.message : dispatchText('errOther', language);
}
