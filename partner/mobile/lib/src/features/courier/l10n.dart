import '../../l10n/l10n.dart';

/// Texts of the `courier` feature (giving an order to a courier). Keys start with `courier.`.
const L10nTable courierL10n = <String, L10nText>{
  'courier.title': L10nText(
    uz: 'Kuryerni tanlang',
    ru: 'Выберите курьера',
    en: 'Choose a courier',
  ),
  'courier.own': L10nText(
    uz: "Restoran xodimlari",
    ru: 'Сотрудники заведения',
    en: 'Store staff',
  ),
  'courier.fleet': L10nText(
    uz: 'RIZQIM kuryerlari',
    ru: 'Курьеры RIZQIM',
    en: 'RIZQIM couriers',
  ),
  'courier.current': L10nText(
    uz: 'Hozir shu kuryerda',
    ru: 'Сейчас заказ здесь',
    en: 'Has the order now',
  ),
  'courier.send': L10nText(uz: 'Biriktirish', ru: 'Назначить', en: 'Assign'),
  'courier.done': L10nText(
    uz: 'Kuryer biriktirildi',
    ru: 'Курьер назначен',
    en: 'The courier is assigned',
  ),
  'courier.failed': L10nText(
    uz: 'Kuryer biriktirish. {text}',
    ru: 'Назначение курьера. {text}',
    en: 'Assigning the courier. {text}',
  ),
  'courier.none': L10nText(
    uz: "Kuryer yo'q",
    ru: 'Курьеров нет',
    en: 'No couriers',
  ),
  'courier.none.text': L10nText(
    uz: "Bu filialga kuryer qo'shilmagan. Uni restoran egasi qo'shadi.",
    ru: 'В этом филиале нет курьеров. Их добавляет владелец заведения.',
    en: 'This branch has no couriers. The store owner adds them.',
  ),
  'courier.tooLate': L10nText(
    uz: "Endi kuryer biriktirib bo'lmaydi. Holati: «{status}»",
    ru: 'Курьера уже нельзя назначить. Статус: «{status}»',
    en: 'A courier can no longer be assigned. Status: “{status}”',
  ),
};
