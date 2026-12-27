import 'l10n.dart';

/// Texts every screen may use (`common.*`) and the server's refusal codes (`reason.*`). Feature texts live in
/// `features/<x>/l10n.dart`.
const L10nTable commonL10n = <String, L10nText>{
  'common.appName': L10nText(
    uz: 'Rizqim Hamkor',
    ru: 'Rizqim Партнёр',
    en: 'Rizqim Partner',
  ),
  'common.ok': L10nText(uz: 'OK', ru: 'ОК', en: 'OK'),
  'common.cancel': L10nText(uz: 'Bekor qilish', ru: 'Отмена', en: 'Cancel'),
  'common.close': L10nText(uz: 'Yopish', ru: 'Закрыть', en: 'Close'),
  'common.retry': L10nText(
    uz: 'Qayta urinish',
    ru: 'Повторить',
    en: 'Try again',
  ),
  'common.noConnection': L10nText(
    uz: "Aloqa yo'q",
    ru: 'Нет связи',
    en: 'No connection',
  ),
  'common.version': L10nText(
    uz: 'Versiya {version}',
    ru: 'Версия {version}',
    en: 'Version {version}',
  ),
};

/// `data.reason` codes of the server that the app words itself. A code that is not here is shown with the server's
/// own message (AppL10n.reason). Waves H1-H2 add their codes to their own feature tables under `reason.*`.
const L10nTable reasonL10n = <String, L10nText>{
  'reason.partner_app_off': L10nText(
    uz: "Hamkor ilovasi bu do'kon uchun yoqilmagan.",
    ru: 'Приложение партнёра не включено для этого заведения.',
    en: 'The partner app is not enabled for this store.',
  ),
  'reason.app_outdated': L10nText(
    uz: 'Ilova eskirgan. Yangilang.',
    ru: 'Приложение устарело. Обновите его.',
    en: 'The app is out of date. Please update it.',
  ),
  'reason.decision_required': L10nText(
    uz: 'Bu buyurtmani qabul qilish yoki rad etish kerak.',
    ru: 'Этот заказ нужно принять или отклонить.',
    en: 'This order has to be accepted or rejected.',
  ),
  'reason.last_listener': L10nText(
    uz: "Sizdan boshqa signal oluvchi yo'q: avval boshqa xodimga signalni yoqing.",
    ru: 'Кроме вас сигнал никто не получает: сначала включите его другому сотруднику.',
    en: 'Nobody else receives the alarm: turn it on for another staff member first.',
  ),
};
