import '../../l10n/l10n.dart';

/// Texts of the `order_detail` feature (wave K1-A3). Keys start with `orderDetail.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable orderDetailL10n = <String, L10nText>{
  'orderDetail.title': L10nText(uz: 'Buyurtma', ru: 'Заказ', en: 'Order'),
  'orderDetail.back': L10nText(
    uz: 'Buyurtmalarga qaytish',
    ru: 'К заказам',
    en: 'Back to orders',
  ),
  'orderDetail.toBranch': L10nText(
    uz: 'Filialga boring va ovqatni oling',
    ru: 'Поезжайте в филиал и заберите еду',
    en: 'Go to the branch and take the food',
  ),
  'orderDetail.pickedUp': L10nText(
    uz: 'Ovqatni oldim',
    ru: 'Еду забрал(а)',
    en: 'I have the food',
  ),
  'orderDetail.decline': L10nText(
    uz: 'Buyurtmadan voz kechish',
    ru: 'Отказаться от заказа',
    en: 'Give this order up',
  ),
  'orderDetail.arrived': L10nText(
    uz: 'Yetib keldim',
    ru: 'Я на месте',
    en: 'I am there',
  ),
  'orderDetail.wrongAddress': L10nText(
    uz: 'Manzil topilmadi',
    ru: 'Адрес не найден',
    en: 'Cannot find the address',
  ),
  'orderDetail.deliver': L10nText(
    uz: 'Topshirish',
    ru: 'Вручить',
    en: 'Hand over',
  ),
  'orderDetail.fail': L10nText(
    uz: "Yetkazib bo'lmadi",
    ru: 'Не удалось доставить',
    en: 'Could not deliver',
  ),
  'orderDetail.codeHint': L10nText(
    uz: "Topshirishda mijozdan 4 xonali kodni so'rang.",
    ru: 'При вручении спросите у клиента код из 4 цифр.',
    en: 'Ask the customer for the 4-digit code when you hand it over.',
  ),
  'orderDetail.branch': L10nText(uz: 'Filial', ru: 'Филиал', en: 'Branch'),
  'orderDetail.customer': L10nText(uz: 'Mijoz', ru: 'Клиент', en: 'Customer'),
  'orderDetail.items': L10nText(
    uz: 'Paketda',
    ru: 'В пакете',
    en: 'In the bag',
  ),
  'orderDetail.navigate': L10nText(
    uz: "Yo'lni ko'rsatish",
    ru: 'Проложить маршрут',
    en: 'Show the way',
  ),
  'orderDetail.callStore': L10nText(
    uz: "Restoranga qo'ng'iroq",
    ru: 'Позвонить в заведение',
    en: 'Call the store',
  ),
  'orderDetail.callCustomer': L10nText(
    uz: "Mijozga qo'ng'iroq",
    ru: 'Позвонить клиенту',
    en: 'Call the customer',
  ),
  'orderDetail.callCourier': L10nText(
    uz: "Kuryerga qo'ng'iroq",
    ru: 'Позвонить курьеру',
    en: 'Call the courier',
  ),
  'orderDetail.otherCourier': L10nText(
    uz: 'Boshqa kuryer',
    ru: 'Другой курьер',
    en: 'The other courier',
  ),
  'orderDetail.takeOver': L10nText(
    uz: 'Ovqatni kuryerdan oling: {name}',
    ru: 'Заберите еду у курьера: {name}',
    en: 'Take the food from the courier: {name}',
  ),
  'orderDetail.takeOver.text': L10nText(
    uz: "Qo'ng'iroq qilib, uchrashadigan joyni kelishing. Ovqatni olgach, pastdagi tugmani bosing.",
    ru: 'Позвоните и договоритесь о месте встречи. Когда еда будет у вас, нажмите кнопку внизу.',
    en: 'Call and agree where to meet. Press the button below once you have the food.',
  ),
  'orderDetail.takeOver.yes': L10nText(
    uz: 'Ovqatni oldim',
    ru: 'Еду забрал(а)',
    en: 'I have the food',
  ),
  'orderDetail.giveAway': L10nText(
    uz: 'Ovqatni kuryerga bering: {name}',
    ru: 'Передайте еду курьеру: {name}',
    en: 'Give the food to the courier: {name}',
  ),
  'orderDetail.giveAway.text': L10nText(
    uz: "Buyurtma endi o'sha kuryerda. Mijozga bormang. Ovqatni bergach, u ilovasida tasdiqlaydi.",
    ru: 'Заказ теперь у этого курьера. К клиенту не поезжайте. Когда отдадите еду, он подтвердит это у себя.',
    en: "The order is that courier's now. Do not go to the customer. They confirm it in their app once they have the food.",
  ),
  'orderDetail.failed': L10nText(
    uz: "Yetkazib bo'lmadi. Restoran qarorini kuting",
    ru: 'Не удалось доставить. Ждите решения заведения',
    en: 'Could not deliver. Wait for the store',
  ),
  'orderDetail.failed.text': L10nText(
    uz: "Restoran mijoz bilan bog'lanadi. Ovqat sizda tursin.",
    ru: 'Заведение свяжется с клиентом. Еда пока у вас.',
    en: 'The store will contact the customer. Keep the food with you.',
  ),
  'orderDetail.failed.why': L10nText(uz: 'Sabab', ru: 'Причина', en: 'Reason'),
  'orderDetail.returned': L10nText(
    uz: "Ovqat restoranga qaytarildi",
    ru: 'Еда возвращена в заведение',
    en: 'The food is back at the store',
  ),
  'orderDetail.returned.text': L10nText(
    uz: "Sizdan boshqa narsa talab qilinmaydi. Buyurtma bilan nima qilishni restoran hal qiladi.",
    ru: 'От вас больше ничего не нужно. Что делать с заказом, решит заведение.',
    en: 'Nothing more is needed from you. The store decides what to do with the order.',
  ),
  'orderDetail.lost.text': L10nText(
    uz: "Buyurtma bilan nima qilishni restoran hal qiladi.",
    ru: 'Что делать с заказом, решит заведение.',
    en: 'The store decides what to do with the order.',
  ),
  'orderDetail.return': L10nText(
    uz: "Ovqatni restoranga qaytardim",
    ru: 'Еду вернул(а) в заведение',
    en: 'I brought the food back',
  ),
  'orderDetail.return.wait': L10nText(
    uz: "Restoran javobini kuting. Qaytarishgacha {time} qoldi",
    ru: 'Ждите ответа заведения. До возврата осталось {time}',
    en: 'Wait for the store. You can bring it back in {time}',
  ),
  'orderDetail.return.ask': L10nText(
    uz: "Ovqat restorandami?",
    ru: 'Еда уже в заведении?',
    en: 'Is the food at the store?',
  ),
  'orderDetail.return.askText': L10nText(
    uz: "Ovqatni restoran xodimiga topshirgan bo'lsangizgina tasdiqlang.",
    ru: 'Подтвердите, только если отдали еду сотруднику заведения.',
    en: 'Confirm only if you gave the food to somebody at the store.',
  ),
  'orderDetail.return.yes': L10nText(
    uz: 'Ha, topshirdim',
    ru: 'Да, отдал(а)',
    en: 'Yes, I did',
  ),
  'orderDetail.customerBack': L10nText(
    uz: 'Mijoz topildi, topshiraman',
    ru: 'Клиент нашёлся, вручаю',
    en: 'The customer is here now',
  ),
  'orderDetail.canceled': L10nText(
    uz: 'Bekor qilindi! Mijozga bermang',
    ru: 'Отменён! Клиенту не отдавайте',
    en: 'Cancelled! Do not hand it over',
  ),
  'orderDetail.canceled.text': L10nText(
    uz: "Ovqatni restoranga qaytaring.",
    ru: 'Верните еду в заведение.',
    en: 'Bring the food back to the store.',
  ),
  'orderDetail.done.delivered': L10nText(
    uz: 'Topshirildi',
    ru: 'Вручено',
    en: 'Delivered',
  ),
  'orderDetail.done.cash': L10nText(
    uz: 'Mijozdan olingan naqd pul: {sum}',
    ru: 'Взято наличными: {sum}',
    en: 'Cash taken: {sum}',
  ),
  'orderDetail.done.earned': L10nText(
    uz: 'Shu buyurtma uchun haqingiz',
    ru: 'Ваша оплата за этот заказ',
    en: 'Your pay for this order',
  ),
  'orderDetail.done.returned': L10nText(
    uz: "Ovqat restoranga qaytarildi",
    ru: 'Еда возвращена в заведение',
    en: 'The food is back at the store',
  ),
  'orderDetail.done.canceled': L10nText(
    uz: 'Buyurtma bekor qilindi',
    ru: 'Заказ отменён',
    en: 'The order was cancelled',
  ),
  'orderDetail.gone': L10nText(
    uz: 'Bu buyurtma endi sizda emas',
    ru: 'Этот заказ больше не у вас',
    en: 'This order is no longer yours',
  ),
  'orderDetail.gone.text': L10nText(
    uz: "Restoran uni qaytarib olgan, boshqa kuryerga bergan yoki u tugagan. Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling.",
    ru: 'Заведение забрало его, передало другому курьеру, или заказ завершён. Если еда у вас, позвоните в заведение.',
    en: 'The store took it back or gave it to somebody else, or it is finished. If you have the food, call the store.',
  ),
  'orderDetail.unknown': L10nText(
    uz: "Bu holatni ilovaning ushbu versiyasi bilmaydi. Restoranga qo'ng'iroq qiling va ilovani yangilang.",
    ru: 'Эта версия приложения не знает такого состояния. Позвоните в заведение и обновите приложение.',
    en: 'This version of the app does not know this state. Call the store and update the app.',
  ),
};
