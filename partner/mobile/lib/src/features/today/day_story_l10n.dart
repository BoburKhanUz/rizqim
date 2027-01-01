import '../../l10n/l10n.dart';

/// Texts of "Kechagi kun" (`today.ds.*`): the panel's own, word for word (partner/web/src/i18n/sections/daystory.ts).
/// `{when}` is the day compared with, already in the case the sentence needs (day_words.dart).
/// test/day_story_words_test.dart fails when the two differ.
const L10nTable dayStoryL10n = <String, L10nText>{
  'today.ds.title': L10nText(
    uz: 'Kechagi kun',
    ru: 'Вчерашний день',
    en: 'Yesterday',
  ),
  'today.ds.profit': L10nText(uz: 'Foyda', ru: 'Прибыль', en: 'Profit'),
  'today.ds.revenue': L10nText(
    uz: 'Taomlar tushumi',
    ru: 'Выручка с блюд',
    en: 'Dish sales',
  ),
  'today.ds.cardProfit': L10nText(
    uz: 'Kechagi kun, foyda',
    ru: 'Вчерашний день, прибыль',
    en: 'Yesterday, profit',
  ),
  'today.ds.cardRevenue': L10nText(
    uz: 'Kechagi kun, taomlar tushumi',
    ru: 'Вчерашний день, выручка с блюд',
    en: 'Yesterday, dish sales',
  ),
  'today.ds.more': L10nText(
    uz: "{sum} ko'p",
    ru: 'на {sum} больше',
    en: '{sum} more',
  ),
  'today.ds.less': L10nText(
    uz: '{sum} kam',
    ru: 'на {sum} меньше',
    en: '{sum} less',
  ),
  'today.ds.same': L10nText(
    uz: "Deyarli o'zgarmadi",
    ru: 'Почти не изменилось',
    en: 'Almost no change',
  ),
  'today.ds.whyMore': L10nText(
    uz: "Nega ko'paydi",
    ru: 'Почему больше',
    en: 'Why it went up',
  ),
  'today.ds.whyLess': L10nText(
    uz: 'Nega kamaydi',
    ru: 'Почему меньше',
    en: 'Why it went down',
  ),
  'today.ds.noBigReason': L10nText(
    uz: 'Bitta katta sabab topilmadi.',
    ru: 'Одной большой причины не нашлось.',
    en: 'No single big reason was found.',
  ),
  'today.ds.other': L10nText(
    uz: 'Boshqa sabablar',
    ru: 'Другие причины',
    en: 'Other reasons',
  ),
  'today.ds.noBase': L10nText(
    uz: "Solishtirib bo'lmaydi: oldingi to'rt haftaning shu kunida sotuv bo'lmagan yoki bayram bo'lgan.",
    ru: 'Сравнить не с чем: в этот день недели за последние четыре недели продаж не было или был праздник.',
    en: 'Nothing to compare with: on this weekday in the last four weeks there were no sales, or it was a holiday.',
  ),
  'today.ds.noSales': L10nText(
    uz: "Bu kuni sotuv bo'lmagan",
    ru: 'В этот день продаж не было',
    en: 'There were no sales on this day',
  ),
  'today.ds.open': L10nText(
    uz: 'Smena hali yopilmagan',
    ru: 'Смена ещё не закрыта',
    en: 'The shift is not closed yet',
  ),
  'today.ds.openText': L10nText(
    uz: "Smena yopilgach, kun natijasi shu yerda ko'rinadi.",
    ru: 'Когда смену закроют, итог дня появится здесь.',
    en: "Once the shift is closed, the day's result appears here.",
  ),
  'today.ds.unit_piece': L10nText(uz: '{n} ta', ru: '{n} шт.', en: '{n}'),
  'today.ds.unit_kg': L10nText(uz: '{n} kg', ru: '{n} кг', en: '{n} kg'),
  'today.ds.unit_l': L10nText(uz: '{n} l', ru: '{n} л', en: '{n} l'),
  'today.ds.per_piece': L10nText(uz: 'Donasi', ru: 'за штуку', en: 'One piece'),
  'today.ds.per_kg': L10nText(
    uz: 'Kilosi',
    ru: 'за килограмм',
    en: 'A kilogram',
  ),
  'today.ds.per_l': L10nText(uz: 'Litri', ru: 'за литр', en: 'A litre'),
  'today.ds.sold': L10nText(
    uz: '{n} sotilgan.',
    ru: 'Продано {n}.',
    en: '{n} sold.',
  ),
  'today.ds.soldNone': L10nText(
    uz: 'Bu kuni sotilmagan.',
    ru: 'В этот день не продавалось.',
    en: 'None sold on this day.',
  ),
  'today.ds.before': L10nText(
    uz: '{when} {n} edi.',
    ru: '{when} было {n}.',
    en: '{when} it was {n}.',
  ),
  'today.ds.beforeNone': L10nText(
    uz: '{when} sotilmagan.',
    ru: '{when} не продавалось.',
    en: '{when} none were sold.',
  ),
  'today.ds.soldBefore': L10nText(
    uz: '{when} {n} sotilgan.',
    ru: '{when} продано {n}.',
    en: '{when} it sold {n}.',
  ),
  'today.ds.lossMore': L10nText(
    uz: "Zarar keltiradigan {name} ko'p sotildi",
    ru: 'Убыточное блюдо {name}: продано больше',
    en: 'Loss-making {name} sold more',
  ),
  'today.ds.lossLess': L10nText(
    uz: 'Zarar keltiradigan {name} kam sotildi',
    ru: 'Убыточное блюдо {name}: продано меньше',
    en: 'Loss-making {name} sold less',
  ),
  'today.ds.lossSold': L10nText(
    uz: '{before} edi, {now} sotildi.',
    ru: 'Было {before}, продано {now}.',
    en: 'It was {before}, now {now} sold.',
  ),
  'today.ds.lossNew': L10nText(
    uz: 'Oldin sotilmagan edi, {now} sotildi.',
    ru: 'Раньше не продавалось, продано {now}.',
    en: 'None were sold before, now {now} sold.',
  ),
  'today.ds.lossNone': L10nText(
    uz: '{before} edi, bu kuni sotilmadi.',
    ru: 'Было {before}, в этот день не продавалось.',
    en: 'It was {before}, none sold on this day.',
  ),
  'today.ds.loss_piece': L10nText(
    uz: 'Har biri {sum} zarar keltiradi.',
    ru: 'Каждая штука приносит убыток {sum}.',
    en: 'Each one loses {sum}.',
  ),
  'today.ds.loss_kg': L10nText(
    uz: 'Har kilosi {sum} zarar keltiradi.',
    ru: 'Каждый килограмм приносит убыток {sum}.',
    en: 'Each kilogram loses {sum}.',
  ),
  'today.ds.loss_l': L10nText(
    uz: 'Har litri {sum} zarar keltiradi.',
    ru: 'Каждый литр приносит убыток {sum}.',
    en: 'Each litre loses {sum}.',
  ),
  'today.ds.soldOut': L10nText(
    uz: '{name} erta tugadi',
    ru: '{name}: закончилось рано',
    en: '{name} ran out early',
  ),
  'today.ds.soldOutAt': L10nText(
    uz: '{at} dan keyin sotilmagan.',
    ru: 'После {at} не продавалось.',
    en: 'Not sold after {at}.',
  ),
  'today.ds.notOnSale': L10nText(
    uz: "{name} sotuvda bo'lmadi",
    ru: '{name}: не было в продаже',
    en: '{name} was not on sale',
  ),
  'today.ds.notOnSaleText': L10nText(
    uz: "Kun bo'yi buyurtma qilib bo'lmagan.",
    ru: 'Весь день нельзя было заказать.',
    en: 'It could not be ordered all day.',
  ),
  'today.ds.dishMore': L10nText(
    uz: "{name} ko'p sotildi",
    ru: '{name}: продано больше',
    en: '{name} sold more',
  ),
  'today.ds.dishLess': L10nText(
    uz: '{name} kam sotildi',
    ru: '{name}: продано меньше',
    en: '{name} sold less',
  ),
  'today.ds.channel_hall': L10nText(
    uz: 'Zalda buyurtma',
    ru: 'в зале',
    en: 'Dine-in',
  ),
  'today.ds.channel_takeaway': L10nText(
    uz: 'Olib ketish',
    ru: 'навынос',
    en: 'Takeaway',
  ),
  'today.ds.channel_aggregator': L10nText(
    uz: 'Agregator buyurtmasi',
    ru: 'из агрегаторов',
    en: 'Aggregator',
  ),
  'today.ds.channel_online': L10nText(
    uz: 'Onlayn buyurtma',
    ru: 'онлайн',
    en: 'Online',
  ),
  'today.ds.channelMore': L10nText(
    uz: "{channel} ko'paydi",
    ru: 'Заказов {channel} стало больше',
    en: '{channel} orders went up',
  ),
  'today.ds.channelLess': L10nText(
    uz: '{channel} kamaydi',
    ru: 'Заказов {channel} стало меньше',
    en: '{channel} orders went down',
  ),
  'today.ds.orders': L10nText(
    uz: '{n} ta.',
    ru: 'Заказов: {n}.',
    en: 'Orders: {n}.',
  ),
  'today.ds.discountMore': L10nText(
    uz: "Chegirma ko'p berildi",
    ru: 'Скидок дали больше',
    en: 'More discounts were given',
  ),
  'today.ds.discountLess': L10nText(
    uz: 'Chegirma kam berildi',
    ru: 'Скидок дали меньше',
    en: 'Fewer discounts were given',
  ),
  'today.ds.discountNow': L10nText(
    uz: '{sum} berilgan.',
    ru: 'Дали {sum}.',
    en: '{sum} given.',
  ),
  'today.ds.discountNone': L10nText(
    uz: "Bu kuni chegirma bo'lmagan.",
    ru: 'В этот день скидок не было.',
    en: 'No discounts on this day.',
  ),
  'today.ds.discountBeforeNone': L10nText(
    uz: "O'tgan safar chegirma bo'lmagan.",
    ru: 'В прошлый раз скидок не было.',
    en: 'Last time there were none.',
  ),
  'today.ds.priceUp': L10nText(
    uz: '{name} narxi oshdi',
    ru: '{name}: цена выросла',
    en: '{name} price went up',
  ),
  'today.ds.priceDown': L10nText(
    uz: '{name} narxi tushdi',
    ru: '{name}: цена снизилась',
    en: '{name} price went down',
  ),
  'today.ds.priceUpText': L10nText(
    uz: "{from} dan {to} so'mga chiqqan. Shundan keyin bu kuni {n} sotilgan.",
    ru: 'Была {from}, стала {to} сум. После этого за день продано {n}.',
    en: 'From {from} to {to} UZS. After that {n} sold on this day.',
  ),
  'today.ds.priceDownText': L10nText(
    uz: "{from} dan {to} so'mga tushgan. Shundan keyin bu kuni {n} sotilgan.",
    ru: 'Была {from}, стала {to} сум. После этого за день продано {n}.',
    en: 'From {from} to {to} UZS. After that {n} sold on this day.',
  ),
  'today.ds.dearer': L10nText(
    uz: '{name} qimmatlashdi',
    ru: '{name}: стало дороже',
    en: '{name} got dearer',
  ),
  'today.ds.cheaper': L10nText(
    uz: '{name} arzonlashdi',
    ru: '{name}: стало дешевле',
    en: '{name} got cheaper',
  ),
  'today.ds.dearerText': L10nText(
    uz: "{per} {from} dan {to} so'mga chiqqan, {n} ishlatilgan.",
    ru: 'Цена {per} была {from}, стала {to} сум, ушло {n}.',
    en: '{per} went from {from} to {to} UZS, {n} used.',
  ),
  'today.ds.cheaperText': L10nText(
    uz: "{per} {from} dan {to} so'mga tushgan, {n} ishlatilgan.",
    ru: 'Цена {per} была {from}, стала {to} сум, ушло {n}.',
    en: '{per} went from {from} to {to} UZS, {n} used.',
  ),
  'today.ds.costUp': L10nText(
    uz: 'Taomlar tannarxi oshdi',
    ru: 'Себестоимость блюд выросла',
    en: 'Dishes cost more to make',
  ),
  'today.ds.costDown': L10nText(
    uz: 'Taomlar tannarxi tushdi',
    ru: 'Себестоимость блюд снизилась',
    en: 'Dishes cost less to make',
  ),
  'today.ds.costUpText': L10nText(
    uz: "Shuncha taomga o'tgan safardagidan ko'proq masalliq puli ketgan.",
    ru: 'На столько же блюд ушло больше денег за продукты, чем в прошлый раз.',
    en: 'The same dishes took more money for ingredients than last time.',
  ),
  'today.ds.costDownText': L10nText(
    uz: "Shuncha taomga o'tgan safardagidan kamroq masalliq puli ketgan.",
    ru: 'На столько же блюд ушло меньше денег за продукты, чем в прошлый раз.',
    en: 'The same dishes took less money for ingredients than last time.',
  ),
  'today.ds.profitPart': L10nText(
    uz: 'Taxminiy foyda',
    ru: 'Примерная прибыль',
    en: 'Estimated profit',
  ),
  'today.ds.cardProfitPart': L10nText(
    uz: 'Kechagi kun, taxminiy foyda',
    ru: 'Вчерашний день, примерная прибыль',
    en: 'Yesterday, estimated profit',
  ),
  'today.ds.coverage': L10nText(
    uz: "Tannarxi kiritilgan taomlar bo'yicha: sotuvning {n} %",
    ru: 'По блюдам, у которых указана себестоимость: {n} % продаж',
    en: 'From dishes with a known cost: {n}% of sales',
  ),
  'today.ds.knownOnBoth': L10nText(
    uz: "Faqat retsepti o'zgarmagan taomlar solishtirildi.",
    ru: 'Сравнили только блюда, у которых рецепт не менялся.',
    en: 'Only dishes whose recipe did not change were compared.',
  ),
  'today.ds.refunded': L10nText(
    uz: 'Qaytarilgan pul ayirilmagan: {sum}',
    ru: 'Возвращённые деньги не вычтены: {sum}',
    en: 'Refunds are not taken off: {sum}',
  ),
  'today.ds.holiday': L10nText(
    uz: 'Bu kuni bayram edi.',
    ru: 'В этот день был праздник.',
    en: 'This day was a holiday.',
  ),
  'today.ds.baseOpen': L10nText(
    uz: "Solishtirib bo'lmaydi: {day} kunidagi smena hali yopilmagan.",
    ru: 'Сравнить не с чем: смена за день «{day}» ещё не закрыта.',
    en: 'Nothing to compare with: the shift of {day} is not closed yet.',
  ),
  'today.ds.future': L10nText(
    uz: 'Bu kun hali kelmagan',
    ru: 'Этот день ещё не наступил',
    en: 'This day has not come yet',
  ),
  'today.ds.branchClosed': L10nText(
    uz: "{name}: sotuv bo'lmadi",
    ru: '{name}: продаж не было',
    en: '{name}: no sales',
  ),
  'today.ds.branchClosedText': L10nText(
    uz: "{when} bu filialda sotuv bo'lgan.",
    ru: '{when} в этом филиале продажи были.',
    en: '{when} this branch had sales.',
  ),
  'today.ds.branchOpened': L10nText(
    uz: "{name}: sotuv qo'shildi",
    ru: '{name}: добавились продажи',
    en: '{name}: sales added',
  ),
  'today.ds.branchOpenedText': L10nText(
    uz: "{when} bu filialda sotuv bo'lmagan.",
    ru: '{when} в этом филиале продаж не было.',
    en: '{when} this branch had no sales.',
  ),
  'today.ds.takenOff': L10nText(
    uz: '{name} sotuvdan olindi',
    ru: '{name}: сняли с продажи',
    en: '{name} was taken off sale',
  ),
  'today.ds.takenOffAt': L10nText(
    uz: '{at} dan keyin sotilmagan.',
    ru: 'После {at} не продавалось.',
    en: 'Not sold after {at}.',
  ),
  'today.ds.soldAfter': L10nText(
    uz: '{when} shu soatdan keyin {n} sotilgan.',
    ru: '{when} после этого часа продано {n}.',
    en: '{when} it sold {n} after that hour.',
  ),
  'today.ds.ordersBefore': L10nText(
    uz: '{when} {n} ta edi.',
    ru: '{when} было {n}.',
    en: '{when} it was {n}.',
  ),
  'today.ds.ordersNone': L10nText(
    uz: "Bu kuni bunday buyurtma bo'lmagan.",
    ru: 'В этот день таких заказов не было.',
    en: 'No such orders on this day.',
  ),
  'today.ds.ordersBeforeNone': L10nText(
    uz: "{when} bunday buyurtma bo'lmagan.",
    ru: '{when} таких заказов не было.',
    en: '{when} there were no such orders.',
  ),
  'today.ds.bill_hall': L10nText(uz: 'Zalda', ru: 'в зале', en: 'Dine-in'),
  'today.ds.bill_takeaway': L10nText(
    uz: 'Olib ketishda',
    ru: 'навынос',
    en: 'Takeaway',
  ),
  'today.ds.bill_aggregator': L10nText(
    uz: 'Agregatorda',
    ru: 'в агрегаторах',
    en: 'Aggregator',
  ),
  'today.ds.bill_online': L10nText(
    uz: 'Onlayn buyurtmada',
    ru: 'онлайн',
    en: 'Online',
  ),
  'today.ds.billUp': L10nText(
    uz: "{channel} o'rtacha chek kattalashdi",
    ru: 'Средний чек {channel} вырос',
    en: '{channel} average bill went up',
  ),
  'today.ds.billDown': L10nText(
    uz: "{channel} o'rtacha chek kichraydi",
    ru: 'Средний чек {channel} снизился',
    en: '{channel} average bill went down',
  ),
  'today.ds.billUpText': L10nText(
    uz: "{from} dan {to} so'mga chiqqan, {n} ta buyurtma bo'lgan.",
    ru: 'Был {from}, стал {to} сум, заказов: {n}.',
    en: 'From {from} to {to} UZS, orders: {n}.',
  ),
  'today.ds.billDownText': L10nText(
    uz: "{from} dan {to} so'mga tushgan, {n} ta buyurtma bo'lgan.",
    ru: 'Был {from}, стал {to} сум, заказов: {n}.',
    en: 'From {from} to {to} UZS, orders: {n}.',
  ),
  'today.ds.additionsProfitUp': L10nText(
    uz: "Qo'shimchalar foydasi ko'paydi",
    ru: 'Прибыль с добавок выросла',
    en: 'Profit from additions went up',
  ),
  'today.ds.additionsProfitDown': L10nText(
    uz: "Qo'shimchalar foydasi kamaydi",
    ru: 'Прибыль с добавок снизилась',
    en: 'Profit from additions went down',
  ),
  'today.ds.additionsUp': L10nText(
    uz: "Qo'shimchalar tushumi ko'paydi",
    ru: 'Выручка с добавок выросла',
    en: 'Sales of additions went up',
  ),
  'today.ds.additionsDown': L10nText(
    uz: "Qo'shimchalar tushumi kamaydi",
    ru: 'Выручка с добавок снизилась',
    en: 'Sales of additions went down',
  ),
  'today.ds.sumNow': L10nText(
    uz: "Bu kuni {sum} bo'lgan.",
    ru: 'В этот день: {sum}.',
    en: 'On this day: {sum}.',
  ),
  'today.ds.sumBefore': L10nText(
    uz: "O'tgan safar {sum} edi.",
    ru: 'В прошлый раз: {sum}.',
    en: 'Last time: {sum}.',
  ),
};
