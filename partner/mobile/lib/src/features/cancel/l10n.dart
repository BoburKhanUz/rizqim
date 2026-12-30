import '../../l10n/l10n.dart';

/// Texts of the `cancel` feature (rejecting a new order, cancelling an accepted one). Keys start with `cancel.`.
const L10nTable cancelL10n = <String, L10nText>{
  'cancel.reject.title': L10nText(
    uz: 'Buyurtmani rad etish',
    ru: 'Отклонить заказ',
    en: 'Reject the order',
  ),
  'cancel.cancel.title': L10nText(
    uz: 'Bekor qilish',
    ru: 'Отменить заказ',
    en: 'Cancel the order',
  ),
  'cancel.reason': L10nText(uz: 'Sababi', ru: 'Причина', en: 'Reason'),
  'cancel.note': L10nText(
    uz: 'Izoh (shart emas)',
    ru: 'Комментарий (необязательно)',
    en: 'Note (optional)',
  ),
  'cancel.note.needed': L10nText(
    uz: 'Sababini yozing',
    ru: 'Напишите причину',
    en: 'Write the reason',
  ),
  'cancel.reject.ask': L10nText(
    uz: 'Buyurtma rad etilsinmi?',
    ru: 'Отклонить заказ?',
    en: 'Reject this order?',
  ),
  'cancel.cancel.ask': L10nText(
    uz: 'Buyurtma bekor qilinsinmi?',
    ru: 'Отменить заказ?',
    en: 'Cancel this order?',
  ),
  'cancel.reject.yes': L10nText(uz: 'Rad etish', ru: 'Отклонить', en: 'Reject'),
  'cancel.cancel.yes': L10nText(
    uz: 'Buyurtmani bekor qilish',
    ru: 'Отменить заказ',
    en: 'Cancel the order',
  ),
  'cancel.no': L10nText(
    uz: "Yo'q, qolsin",
    ru: 'Нет, оставить',
    en: 'No, keep it',
  ),
  'cancel.reject.hold': L10nText(
    uz: 'Rad etish uchun bosib turing',
    ru: 'Удерживайте, чтобы отклонить',
    en: 'Hold to reject',
  ),
  'cancel.cancel.hold': L10nText(
    uz: 'Bekor qilish uchun bosib turing',
    ru: 'Удерживайте, чтобы отменить',
    en: 'Hold to cancel the order',
  ),
  // Puts the keyboard away: the text about the money and the button to hold are under it
  'cancel.typed': L10nText(uz: "Yozib bo'ldim", ru: 'Готово', en: 'Done'),
  'cancel.reject.done': L10nText(
    uz: 'Buyurtma rad etildi',
    ru: 'Заказ отклонён',
    en: 'The order is rejected',
  ),
  'cancel.cancel.done': L10nText(
    uz: 'Buyurtma bekor qilindi',
    ru: 'Заказ отменён',
    en: 'The order is cancelled',
  ),
  'cancel.reject.failed': L10nText(
    uz: 'Rad etish. {text}',
    ru: 'Отклонение заказа. {text}',
    en: 'Rejecting the order. {text}',
  ),
  'cancel.cancel.failed': L10nText(
    uz: 'Bekor qilish. {text}',
    ru: 'Отмена заказа. {text}',
    en: 'Cancelling the order. {text}',
  ),
  'cancel.holding': L10nText(
    uz: "Qo'yib yubormang…",
    ru: 'Не отпускайте…',
    en: 'Keep holding…',
  ),
  'cancel.holdHint': L10nText(
    uz: 'Tugmani ikki soniya bosib turing',
    ru: 'Удерживайте кнопку две секунды',
    en: 'Hold the button for two seconds',
  ),
  'cancel.changed': L10nText(
    uz: "Buyurtma shu orada o'zgardi. Yuqoridagi matnni qayta o'qing.",
    ru: 'Заказ за это время изменился. Прочитайте текст выше ещё раз.',
    en: 'The order has changed meanwhile. Read the text above again.',
  ),
  'cancel.notAllowed': L10nText(
    uz: "Bu buyurtmani bekor qilib bo'lmaydi",
    ru: 'Этот заказ нельзя отменить',
    en: 'This order cannot be cancelled',
  ),
  'cancel.finished': L10nText(
    uz: 'Buyurtma yopilgan: «{status}»',
    ru: 'Заказ закрыт: «{status}»',
    en: 'The order is closed: “{status}”',
  ),
  // --- where the customer's money goes (RefundRoute); in Uzbek the server's own sentence is shown
  'cancel.refund.none': L10nText(
    uz: "Mijozga qaytariladigan pul yo'q.",
    ru: 'Возвращать клиенту нечего.',
    en: 'There is no money to give back.',
  ),
  'cancel.refund.balance': L10nText(
    uz: '{sum} mijozning keshbek balansiga qaytadi.',
    ru: '{sum} вернётся на кешбэк-баланс клиента.',
    en: '{sum} goes back to the customer’s cashback balance.',
  ),
  // Paylov is only asked after the cancellation and may refuse: nothing is promised here
  'cancel.refund.auto': L10nText(
    uz: "{sum} uchun Paylov'ga qaytarish so'rovi yuboriladi. Paylov rad etsa, pulni qo'lda qaytarish kerak bo'ladi.",
    ru: '{sum}: в Paylov уйдёт запрос на возврат клиенту. Если Paylov откажет, деньги нужно будет вернуть вручную.',
    en: '{sum}: Paylov will be asked to give it back to the customer. If Paylov refuses, it has to be given back by hand.',
  ),
  'cancel.refund.manual': L10nText(
    uz: "{sum} mijozga qo'lda qaytarilishi kerak.",
    ru: '{sum} нужно вернуть клиенту вручную.',
    en: '{sum} has to be given back to the customer by hand.',
  ),
  'cancel.refund.store': L10nText(
    uz: "{sum} mijozga qaytarilishi kerak: pulni restoraningiz o'z hisobidan qaytaradi.",
    ru: '{sum} нужно вернуть клиенту: деньги возвращает ваше заведение со своего счёта.',
    en: '{sum} has to go back to the customer: your store pays it from its own account.',
  ),
};
