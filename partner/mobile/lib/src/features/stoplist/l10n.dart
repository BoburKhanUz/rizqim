import '../../l10n/l10n.dart';

/// Texts of the `stoplist` feature. Keys start with `stoplist.`; a refusal code of the server goes under
/// `reason.<code>`. Every text is written in the three languages (test/l10n_test.dart checks it).
const L10nTable stoplistL10n = <String, L10nText>{
  'stoplist.title': L10nText(uz: 'Stop-list', ru: 'Стоп-лист', en: 'Stop list'),
  'stoplist.which': L10nText(
    uz: "Stop-list har filialda o'ziniki. Filialni tanlang.",
    ru: 'У каждого филиала свой стоп-лист. Выберите филиал.',
    en: 'Every branch has its own stop list. Choose a branch.',
  ),
  'stoplist.search': L10nText(
    uz: 'Taom qidirish',
    ru: 'Найти блюдо',
    en: 'Find a dish',
  ),
  'stoplist.search.clear': L10nText(
    uz: 'Qidiruvni tozalash',
    ru: 'Очистить поиск',
    en: 'Clear the search',
  ),
  'stoplist.tab.menu': L10nText(uz: 'Menyu', ru: 'Меню', en: 'Menu'),
  'stoplist.tab.stopped': L10nText(
    uz: 'Stopda: {n}',
    ru: 'На стопе: {n}',
    en: 'Stopped: {n}',
  ),
  'stoplist.notFound': L10nText(
    uz: 'Hech narsa topilmadi',
    ru: 'Ничего не найдено',
    en: 'Nothing found',
  ),
  'stoplist.noMenu': L10nText(
    uz: "Menyuda hali taom yo'q",
    ru: 'В меню пока нет блюд',
    en: 'The menu has no dishes yet',
  ),
  'stoplist.noneStopped': L10nText(
    uz: 'Hamma narsa sotuvda',
    ru: 'Всё в продаже',
    en: 'Everything is on sale',
  ),
  'stoplist.stale': L10nText(
    uz: "Ro'yxat yangilanmadi, eskirgan bo'lishi mumkin.",
    ru: 'Список не обновился, он может быть устаревшим.',
    en: 'The list was not updated, it may be out of date.',
  ),
  'stoplist.off': L10nText(
    uz: "Stopda, o'zingiz yoqquningizcha",
    ru: 'На стопе, пока не включите сами',
    en: 'Stopped until you switch it on',
  ),
  'stoplist.off.until': L10nText(
    uz: 'Stopda, {time} gacha',
    ru: 'На стопе до {time}',
    en: 'Stopped until {time}',
  ),
  'stoplist.off.ending': L10nText(
    uz: 'Vaqti tugadi, hozir yoqiladi…',
    ru: 'Время вышло, сейчас включится…',
    en: 'The time is up, switching on…',
  ),
  'stoplist.dishOff': L10nText(
    uz: 'Taom butunlay stopda',
    ru: 'Блюдо целиком на стопе',
    en: 'The whole dish is stopped',
  ),
  'stoplist.without': L10nText(
    uz: 'Sotilmaydi, stopda: {names}',
    ru: 'Не продаётся, на стопе: {names}',
    en: 'Not sold, stopped: {names}',
  ),
  'stoplist.hidden': L10nText(
    uz: "Menyu sozlamasida o'chirilgan",
    ru: 'Выключено в настройках меню',
    en: 'Switched off in the menu settings',
  ),
  'stoplist.batch': L10nText(
    uz: "Qozondan sotiladi: qoldig'ini kassa hisoblaydi",
    ru: 'Продаётся из казана: остаток считает касса',
    en: 'Sold from a batch: the till counts what is left',
  ),
  'stoplist.unsure': L10nText(
    uz: "Aloqa uzildi, holati noma'lum. Tekshirilmoqda…",
    ru: 'Связь прервалась, состояние неизвестно. Проверяем…',
    en: 'The connection broke, the state is not known. Checking…',
  ),
  'stoplist.modifier': L10nText(uz: "Qo'shimcha", ru: 'Добавка', en: 'Extra'),
  'stoplist.ingredient': L10nText(
    uz: 'Masalliq: u kirgan taomlar ham sotilmaydi',
    ru: 'Ингредиент: блюда с ним тоже не продаются',
    en: 'Ingredient: dishes with it are not sold either',
  ),
  'stoplist.by': L10nText(
    uz: "Kim qo'ygan: {name}",
    ru: 'Кто поставил: {name}',
    en: 'Stopped by: {name}',
  ),
  'stoplist.on': L10nText(uz: 'Yoqish', ru: 'Включить', en: 'Switch on'),
  'stoplist.until.title': L10nText(
    uz: "Qachongacha sotilmasin?",
    ru: 'До какого времени не продавать?',
    en: 'Until when is it not sold?',
  ),
  'stoplist.until.manual': L10nText(
    uz: "O'zim yoqqunimcha",
    ru: 'Пока не включу сам(а)',
    en: 'Until I switch it on',
  ),
  'stoplist.until.hours': L10nText(
    uz: '{n} soatga',
    ru: 'На {n} ч',
    en: 'For {n} h',
  ),
  'stoplist.until.close': L10nText(
    uz: 'Yopilguncha',
    ru: 'До закрытия',
    en: 'Until closing',
  ),
};
