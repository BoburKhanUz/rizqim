import 'l10n.dart';

/// Texts every screen may use (`common.*`) and the server's refusal codes (`reason.*`). Feature texts live in
/// `features/<x>/l10n.dart`.
const L10nTable commonL10n = <String, L10nText>{
  'common.appName': L10nText(
    uz: 'Rizqim Kuryer',
    ru: 'Rizqim Курьер',
    en: 'Rizqim Courier',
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
/// own message (CourierL10n.reason). Waves K1-K3 add their codes to their own feature tables under `reason.*`.
const L10nTable reasonL10n = <String, L10nText>{
  'reason.courier_app_off': L10nText(
    uz: "Kuryer ilovasi bu do'kon uchun yoqilmagan.",
    ru: 'Приложение курьера не включено для этого заведения.',
    en: 'The courier app is not enabled for this store.',
  ),
  'reason.app_outdated': L10nText(
    uz: 'Ilova eskirgan. Yangilang.',
    ru: 'Приложение устарело. Обновите его.',
    en: 'The app is out of date. Please update it.',
  ),
};
