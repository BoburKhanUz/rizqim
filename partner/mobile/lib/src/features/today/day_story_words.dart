import 'package:partner_data/partner_data.dart';
import 'package:rizqim_core/rizqim_core.dart';

import '../../l10n/l10n.dart';
import 'day_words.dart';

// The sentences of "Kechagi kun", as the panel says them (partner/web/src/components/daystory/storyWords.ts): both are
// held to test/fixtures/day_story_words.json. The numbers are the server's facts, printed; nothing is guessed here.

const String _minus = '−';

RzLocale _localeOf(AppL10n tr) => RzLocale.parse(tr.language.code);

/// In whole so'm, as the panel; a loss has a true minus sign.
String storyMoney(AppL10n tr, String amount) =>
    Money.parse(amount).format(_localeOf(tr)).replaceFirst('-', _minus);

/// "−585 200", "+150 000"; `null` for a sum that is no whole so'm.
String? signedAmount(AppL10n tr, String? amount) {
  final Money sum = Money.parse(amount);
  if (sum.isZero) return null;
  final String text = formatNumber(sum, _localeOf(tr));
  return sum.isNegative ? text.replaceFirst('-', _minus) : '+$text';
}

/// "Foyda"; a profit of a part of the sales is "Taxminiy foyda", and [coverageText] says of which part. [card]: with
/// "Kechagi kun" in front.
String figureTitle(AppL10n tr, DayStory story, {bool card = false}) {
  final String key = !story.isProfit
      ? (card ? 'cardRevenue' : 'revenue')
      : story.coveragePercent == null
      ? (card ? 'cardProfit' : 'profit')
      : (card ? 'cardProfitPart' : 'profitPart');
  return tr.t('today.ds.$key');
}

String? coverageText(AppL10n tr, DayStory story) =>
    switch (story.coveragePercent) {
      final double n => tr.t('today.ds.coverage', <String, Object?>{
        'n': _decimal(tr, n),
      }),
      null => null,
    };

String? refundedText(AppL10n tr, DayStory story) => switch (story.refunded) {
  final String sum => tr.t('today.ds.refunded', <String, Object?>{
    'sum': storyMoney(tr, sum),
  }),
  null => null,
};

/// "970 000 so'm kam", "Deyarli o'zgarmadi"; `null` when there was nothing to compare with.
String? differenceText(AppL10n tr, DayStory story) {
  final String? difference = story.difference;
  if (difference == null || story.direction == DayStoryDirection.none) {
    return null;
  }
  if (story.direction == DayStoryDirection.same) return tr.t('today.ds.same');
  return tr.t(
    story.direction == DayStoryDirection.up ? 'today.ds.more' : 'today.ds.less',
    <String, Object?>{'sum': storyMoney(tr, difference.replaceFirst('-', ''))},
  );
}

/// "o'tgan chorshanbaga nisbatan".
String? comparedText(AppL10n tr, DayStory story) => switch (story.baseDate) {
  final String base => baseInWords(story.date, base, _localeOf(tr)).compared,
  null => null,
};

String storyDay(AppL10n tr, String day) => dayInWords(day, _localeOf(tr));

({String title, String text}) reasonWords(
  AppL10n tr,
  DayStory story,
  DayStoryReason reason,
) {
  final ({String title, String text}) words = _wordsOf(tr, story, reason);
  // "18 шт." ends its sentence itself
  return (title: words.title, text: words.text.replaceAll('..', '.'));
}

/// At most three decimals, no thousands: "1,5", "0,036", "18000,4"; "1.5" in English.
String _decimal(AppL10n tr, double value) {
  final double n = _rounded(value, 1000);
  final String text = n == n.truncateToDouble() ? '${n.toInt()}' : '$n';
  return tr.language == AppLanguage.en ? text : text.replaceFirst('.', ',');
}

double _rounded(double value, int parts) =>
    (value * parts + 0.5).floorToDouble() / parts;

/// "22 ta", "1,5 kg". What was used of an ingredient is told roughly: "34 kg".
String _amountOf(
  AppL10n tr,
  double quantity,
  String unit, {
  bool rough = false,
}) {
  final int parts = !rough
      ? 1000
      : quantity >= 10
      ? 1
      : quantity >= 1
      ? 10
      : 1000;
  final double n = _rounded(quantity, parts);
  return tr
      .t('today.ds.unit_$unit', <String, Object?>{
        'n': n == n.truncateToDouble()
            ? formatNumber(n.toInt(), _localeOf(tr))
            : _decimal(tr, n),
      })
      .replaceAll(' ', nbsp);
}

/// Both prices as whole so'm, or with their tiyin when whole so'm would show the same number twice.
Map<String, Object?> _prices(AppL10n tr, DayStoryReason reason) {
  String whole(String s) => formatNumber(s, _localeOf(tr));
  String exact(String s) => _decimal(tr, double.tryParse(s) ?? 0);
  final String Function(String s) say =
      whole(reason.basePrice) == whole(reason.price) ? exact : whole;
  return <String, Object?>{
    'from': say(reason.basePrice),
    'to': say(reason.price),
  };
}

({String title, String text}) _wordsOf(
  AppL10n tr,
  DayStory story,
  DayStoryReason reason,
) {
  final bool up = !reason.isLoss;
  final String when = baseInWords(
    story.date,
    story.baseDate ?? story.date,
    _localeOf(tr),
  ).when;
  String t(
    String key, [
    Map<String, Object?> args = const <String, Object?>{},
  ]) => tr.t('today.ds.$key', <String, Object?>{'when': when, ...args});
  String amount(double quantity, {bool rough = false}) =>
      _amountOf(tr, quantity, reason.unit, rough: rough);
  Map<String, Object?> sum(String of) => <String, Object?>{
    'sum': storyMoney(tr, of),
  };

  final Map<String, Object?> name = <String, Object?>{'name': reason.name};
  final Map<String, Object?> place = <String, Object?>{
    'name': reason.branch == null
        ? reason.name
        : '${reason.name} (${reason.branch})',
  };
  final Map<String, Object?> at = <String, Object?>{'at': reason.at};
  final Map<String, Object?> sold = <String, Object?>{
    'n': amount(reason.quantity),
  };
  final Map<String, Object?> soldBefore = <String, Object?>{
    'n': amount(reason.baseQuantity),
  };
  // "296 800 so'm berilgan. O'tgan safar 40 000 so'm edi."
  String sums(String now) =>
      '${t(now, sum(reason.price))} ${t('sumBefore', sum(reason.basePrice))}';

  switch (reason.kind) {
    case DayStoryKind.branchClosed:
      return (title: t('branchClosed', name), text: t('branchClosedText'));
    case DayStoryKind.branchOpened:
      return (title: t('branchOpened', name), text: t('branchOpenedText'));
    case DayStoryKind.soldAtLoss:
      // Fewer sold is a plus: the title is about the number, the loss of each stands under it
      final String where = <String>[
        if (reason.channel != null) t('bill_${reason.channel}'),
        ?reason.branch,
      ].join(', ');
      return (
        title: t(up ? 'lossLess' : 'lossMore', <String, Object?>{
          'name': where.isEmpty ? reason.name : '${reason.name} ($where)',
        }),
        text:
            '${t('loss_${reason.unit}', sum(reason.price))} '
            '${t(reason.quantity <= 0
                ? 'lossNone'
                : reason.baseQuantity <= 0
                ? 'lossNew'
                : 'lossSold', <String, Object?>{'now': sold['n'], 'before': soldBefore['n']})}',
      );
    case DayStoryKind.soldOut:
      return (
        title: t('soldOut', place),
        text: '${t('soldOutAt', at)} ${t('soldAfter', soldBefore)}',
      );
    case DayStoryKind.takenOff:
      return (
        title: t('takenOff', place),
        text: '${t('takenOffAt', at)} ${t('soldAfter', soldBefore)}',
      );
    case DayStoryKind.notOnSale:
      return (
        title: t('notOnSale', place),
        text: '${t('notOnSaleText')} ${t('soldBefore', soldBefore)}',
      );
    case DayStoryKind.dishQuantity:
      final String now = reason.quantity > 0 ? t('sold', sold) : t('soldNone');
      final String before = reason.baseQuantity > 0
          ? t('before', soldBefore)
          : t('beforeNone');
      return (
        title: t(up ? 'dishMore' : 'dishLess', name),
        text: '$now $before',
      );
    case DayStoryKind.channelOrders:
      Map<String, Object?> n(int count) => <String, Object?>{
        'n': formatNumber(count, _localeOf(tr)),
      };
      final String now = reason.count > 0
          ? t('orders', n(reason.count))
          : t('ordersNone');
      final String before = reason.baseCount > 0
          ? t('ordersBefore', n(reason.baseCount))
          : t('ordersBeforeNone');
      return (
        title: t(up ? 'channelMore' : 'channelLess', <String, Object?>{
          'channel': t('channel_${reason.channel ?? 'hall'}'),
        }),
        text: '$now $before',
      );
    case DayStoryKind.averageBill:
      return (
        title: t(up ? 'billUp' : 'billDown', <String, Object?>{
          'channel': t('bill_${reason.channel ?? 'hall'}'),
        }),
        text: t(up ? 'billUpText' : 'billDownText', <String, Object?>{
          ..._prices(tr, reason),
          'n': formatNumber(reason.count, _localeOf(tr)),
        }),
      );
    case DayStoryKind.additions:
      final String of = story.isProfit ? 'additionsProfit' : 'additions';
      return (title: t('$of${up ? 'Up' : 'Down'}'), text: sums('sumNow'));
    case DayStoryKind.discount:
      return (
        title: t(up ? 'discountLess' : 'discountMore'),
        text: Money.parse(reason.price).isZero
            ? '${t('discountNone')} ${t('sumBefore', sum(reason.basePrice))}'
            : Money.parse(reason.basePrice).isZero
            ? '${t('discountNow', sum(reason.price))} '
                  '${t('discountBeforeNone')}'
            : sums('discountNow'),
      );
    case DayStoryKind.menuPrice:
      return (
        title: t(up ? 'priceUp' : 'priceDown', name),
        text: t(up ? 'priceUpText' : 'priceDownText', <String, Object?>{
          ..._prices(tr, reason),
          ...sold,
        }),
      );
    case DayStoryKind.ingredientPrice:
      return (
        title: t(up ? 'cheaper' : 'dearer', name),
        text: t(up ? 'cheaperText' : 'dearerText', <String, Object?>{
          'per': t('per_${reason.unit}'),
          ..._prices(tr, reason),
          'n': amount(reason.quantity, rough: true),
        }),
      );
    case DayStoryKind.dishCost:
      return (
        title: t(up ? 'costDown' : 'costUp'),
        text: t(up ? 'costDownText' : 'costUpText'),
      );
  }
}
