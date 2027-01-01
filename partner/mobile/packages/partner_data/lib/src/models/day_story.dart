import 'json.dart';

/// Whether a day could be explained, and why not.
enum DayStoryState {
  future('future'),
  open('open'),
  noSales('no_sales'),
  noBase('no_base'),
  baseOpen('base_open'),
  compared('compared'),

  /// Of a newer server: the day has its figure, and nothing is said of a comparison.
  unknown('');

  const DayStoryState(this.wire);

  final String wire;
}

enum DayStoryDirection {
  up,
  down,
  same,

  /// Not compared.
  none,
}

/// What a reason is about; which facts it has depends on it (`GET /owner/reports/day-story` in the API document).
enum DayStoryKind {
  branchClosed('branch_closed'),
  branchOpened('branch_opened'),
  soldAtLoss('sold_at_loss'),
  soldOut('sold_out'),
  takenOff('taken_off'),
  notOnSale('not_on_sale'),
  dishQuantity('dish_quantity'),
  channelOrders('channel_orders'),
  averageBill('average_bill'),
  additions('additions'),
  discount('discount'),
  menuPrice('menu_price'),
  ingredientPrice('ingredient_price'),
  dishCost('dish_cost');

  const DayStoryKind(this.wire);

  final String wire;
}

/// One reason of the difference, with its money and its facts.
class DayStoryReason {
  const DayStoryReason({
    required this.kind,
    required this.amount,
    required this.name,
    required this.branch,
    required this.channel,
    required this.at,
    required this.quantity,
    required this.baseQuantity,
    required this.unit,
    required this.count,
    required this.baseCount,
    required this.price,
    required this.basePrice,
  });

  static const Set<String> channels = <String>{
    'hall',
    'takeaway',
    'aggregator',
    'online',
  };
  static const Set<String> units = <String>{'piece', 'kg', 'l'};

  /// `null` for one this build has no words for: a newer kind, channel or unit.
  static DayStoryReason? tryParse(Json j) {
    final String? channel = stringOf(j['channel']);
    final String? unit = stringOf(j['unit']);
    final String? amount = moneyOf(j['amount']);
    if (amount == null ||
        _tiyin(amount) == null ||
        channel != null && !channels.contains(channel) ||
        unit != null && !units.contains(unit)) {
      return null;
    }
    for (final DayStoryKind kind in DayStoryKind.values) {
      if (kind.wire != j['kind']) continue;
      return DayStoryReason(
        kind: kind,
        amount: amount,
        name: stringOf(j['name']) ?? '',
        branch: stringOf(j['branch']),
        channel: channel,
        at: stringOf(j['at']) ?? '',
        quantity: doubleOf(j['quantity']) ?? 0,
        baseQuantity: doubleOf(j['base_quantity']) ?? 0,
        unit: unit ?? 'piece',
        count: intOf(j['count']) ?? 0,
        baseCount: intOf(j['base_count']) ?? 0,
        price: moneyOf(j['price']) ?? '0',
        basePrice: moneyOf(j['base_price']) ?? '0',
      );
    }
    return null;
  }

  final DayStoryKind kind;

  /// Signed: above zero it added to the day.
  final String amount;

  /// A dish, an ingredient or a branch.
  final String name;

  /// `null`: only one branch sold anything.
  final String? branch;

  /// One of [channels].
  final String? channel;

  /// "14:10", the store's time.
  final String at;
  final double quantity;
  final double baseQuantity;

  /// One of [units].
  final String unit;
  final int count;
  final int baseCount;
  final String price;
  final String basePrice;

  bool get isLoss => amount.startsWith('-');
}

/// "Kechagi kun" (`GET /owner/reports/day-story`): what a finished business day earned against the same weekday before
/// it, and why it differs.
class DayStory {
  const DayStory({
    required this.date,
    required this.state,
    required this.isHoliday,
    required this.isProfit,
    required this.value,
    required this.coveragePercent,
    required this.isPartCompared,
    required this.refunded,
    required this.baseDate,
    required this.difference,
    required this.direction,
    required this.reasons,
    required this.other,
    required this.hasNewerReasons,
  });

  /// `null` for an answer without its day, or without the figure its state has: a failure, never a day of nothing.
  ///
  /// A reason this build has no words for (a newer server's) is not dropped in silence: its money goes to [other], so
  /// what is shown still adds up to [difference].
  static DayStory? tryParse(Json j) {
    final String? date = _dayOf(j['date']);
    final String? baseDate = _dayOf(j['base_date']);
    final DayStoryState state = DayStoryState.values.firstWhere(
      (DayStoryState s) => s.wire == j['state'],
      orElse: () => DayStoryState.unknown,
    );
    final String? value = moneyOf(j['value']);
    final bool figureless =
        state == DayStoryState.future ||
        state == DayStoryState.open ||
        state == DayStoryState.noSales;
    if (date == null ||
        !figureless && (value == null || _tiyin(value) == null)) {
      return null;
    }
    final String? difference = moneyOf(j['difference']);
    // Words of a comparison need both its day and its money
    final bool compared =
        state == DayStoryState.compared &&
        baseDate != null &&
        _tiyin(difference) != null;
    final List<Json> told = jsonListOf(j['reasons']);
    final List<DayStoryReason> reasons = <DayStoryReason>[
      if (compared)
        for (final Json r in told) ?DayStoryReason.tryParse(r),
    ];
    final bool newer = compared && reasons.length < told.length;
    return DayStory(
      date: date,
      state: state,
      isHoliday: boolOf(j['holiday']),
      isProfit: j['mode'] == 'profit',
      value: figureless ? null : value,
      coveragePercent: doubleOf(j['coverage_percent']),
      isPartCompared: j['compared_value'] != null,
      refunded: moneyOf(j['refunded']),
      baseDate: baseDate,
      difference: compared ? difference : null,
      direction: compared
          ? DayStoryDirection.values.asNameMap()[j['direction']] ??
                DayStoryDirection.none
          : DayStoryDirection.none,
      reasons: List<DayStoryReason>.unmodifiable(reasons),
      other: newer ? _rest(difference!, reasons) : moneyOf(j['other']),
      hasNewerReasons: newer,
    );
  }

  /// `YYYY-MM-DD`, the store's business day.
  final String date;
  final DayStoryState state;
  final bool isHoliday;

  /// Otherwise the dishes' takings: the person may not see costs, or too few of them are known.
  final bool isProfit;

  /// `null`: [state] has no figure ([DayStoryState.open], `future`, `noSales`).
  final String? value;

  /// [value] is the profit of this share of the sales; `null`: of all.
  final double? coveragePercent;

  /// The dishes whose recipe changed between the days are left out of the comparison.
  final bool isPartCompared;

  /// Given back on the day, taken off no figure; `null`: nothing.
  final String? refunded;

  /// The day compared with, or ([DayStoryState.baseOpen]) the one whose shift is open.
  final String? baseDate;
  final String? difference;
  final DayStoryDirection direction;

  /// The largest first.
  final List<DayStoryReason> reasons;

  /// What [reasons] do not explain of [difference].
  final String? other;

  /// Some reasons of the answer are in [other].
  final bool hasNewerReasons;

  static String _rest(String difference, List<DayStoryReason> reasons) {
    int left = _tiyin(difference)!;
    for (final DayStoryReason r in reasons) {
      left -= _tiyin(r.amount)!;
    }
    final int whole = left.abs();
    return '${left < 0 ? '-' : ''}${whole ~/ 100}.'
        '${(whole % 100).toString().padLeft(2, '0')}';
  }
}

String? _dayOf(Object? v) =>
    v is String &&
        RegExp(r'^\d{4}-\d\d-\d\d$').hasMatch(v) &&
        DateTime.tryParse(v) != null
    ? v
    : null;

int? _tiyin(String? money) {
  final RegExpMatch? m = RegExp(r'^(-?)(\d{1,15})(?:\.(\d{1,2}))?$')
      .firstMatch(money ?? '');
  if (m == null) return null;
  final int sum =
      int.parse(m.group(2)!) * 100 +
      int.parse((m.group(3) ?? '').padRight(2, '0'));
  return m.group(1) == '-' ? -sum : sum;
}
