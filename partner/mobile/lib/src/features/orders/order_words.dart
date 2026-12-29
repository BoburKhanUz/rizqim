import 'package:partner_data/partner_data.dart';
import 'package:rizqim_core/rizqim_core.dart';

import '../../l10n/l10n.dart';

// How the order screens word what the server sends: codes to words in the three languages, money, times. The app works
// out no sum: an amount is the server's string, only its digits are grouped.

/// A status in the app's language; one this build does not know as the server words it. [type]: the order's, since only a
/// delivery order is delivered: any other that is `delivered` was handed over.
String statusWord(
  AppL10n tr,
  String code, {
  String fallback = '',
  OrderType? type,
}) {
  final String key =
      code == 'delivered' && type != null && type != OrderType.delivery
      ? 'orders.status.handedOver'
      : 'orders.status.$code';
  if (tr.has(key)) return tr.t(key);
  return fallback.isEmpty ? code : fallback;
}

String orderStatusWord(AppL10n tr, PartnerOrder o) => o.awaitsPayment
    ? tr.t('orders.paid.awaited')
    : statusWord(tr, o.statusCode, fallback: o.statusLabel, type: o.type);

String _wordOr(AppL10n tr, String prefix, String code) {
  final String key = '$prefix.${code.toLowerCase()}';
  return tr.has(key) ? tr.t(key) : code;
}

String typeWord(AppL10n tr, PartnerOrder o) =>
    _wordOr(tr, 'orders.type', o.typeCode);

String paymentMethodWord(AppL10n tr, PartnerOrder o) =>
    _wordOr(tr, 'orders.pay', o.paymentMethod);

/// Whether it is paid. Money that is still to come through a payment service is awaited, not missing: cash is paid when
/// the order is handed over, and nobody pays for an order that is closed.
String paymentStatusWord(AppL10n tr, PartnerOrder o) =>
    o.paymentStatus == 'pending' &&
        !o.isFinished &&
        _online.contains(o.paymentMethod)
    ? tr.t('orders.paid.awaited')
    : _wordOr(tr, 'orders.paid', o.paymentStatus);

const Set<String> _online = <String>{
  'click',
  'payme',
  'uzum',
  'paynet',
  'paylov',
};

/// Why an order was or is being cancelled ([label]: the server's own word, Uzbek).
String cancelReasonWord(AppL10n tr, String code, {String label = ''}) {
  final String key = 'orders.reason.$code';
  if (tr.has(key)) return tr.t(key);
  return label.isEmpty ? code : label;
}

/// The server's decimal string with its digits grouped and the currency.
String moneyWord(AppL10n tr, String? amount) {
  if (amount == null || amount.isEmpty) return '—';
  // Not Money.parse: it reads what it does not understand as 0, and an order that seems to cost nothing is a lie
  final Money? money = Money.tryParse(amount);
  return money?.format(RzLocale.parse(tr.language.code)) ?? amount;
}

/// `true`: there is something to show ("0.00" is not).
bool isSomeMoney(String? amount) =>
    amount != null && RegExp('[1-9]').hasMatch(amount);

/// "2 × Cheeseburger", "1.5 kg Lag'mon".
String lineWord(OrderLine line) => RegExp(r'^\d+$').hasMatch(line.quantityLabel)
    ? '${line.quantityLabel} × ${line.productName}'
    : '${line.quantityLabel} ${line.productName}'.trim();

String itemsWord(PartnerOrder o) => <String>[
  for (final OrderLine l in o.lines)
    if (!l.voided) lineWord(l),
].join(', ');

// --- time -----------------------------------------------------------------------------------------------------------

/// Uzbekistan keeps UTC+5 all year. The phone may stand in any zone: its own is never used.
const Duration _tashkent = Duration(hours: 5);

DateTime tashkentTime(DateTime at) => at.toUtc().add(_tashkent);

/// The day it is in Tashkent at [at], as `orders.history` wants it.
DateTime tashkentDay(DateTime at) {
  final DateTime t = tashkentTime(at);
  return DateTime.utc(t.year, t.month, t.day);
}

String _two(int n) => n.toString().padLeft(2, '0');

/// "14:05".
String clockWord(DateTime? at) {
  if (at == null) return '—';
  final DateTime t = tashkentTime(at);
  return '${_two(t.hour)}:${_two(t.minute)}';
}

/// "14:05", with the date in front when it is not [now]'s day.
String momentWord(DateTime? at, DateTime now) {
  if (at == null) return '—';
  final DateTime t = tashkentTime(at);
  return tashkentDay(at) == tashkentDay(now)
      ? clockWord(at)
      : '${_two(t.day)}.${_two(t.month)} ${clockWord(at)}';
}

/// "45 soniya", "4 daqiqa", "1 soat 5 daqiqa".
String spanWord(AppL10n tr, Duration d) {
  final Duration span = d.isNegative ? Duration.zero : d;
  if (span.inMinutes < 1) {
    return tr.t('orders.span.seconds', <String, Object?>{'n': span.inSeconds});
  }
  if (span.inHours < 1) {
    return tr.t('orders.span.minutes', <String, Object?>{'n': span.inMinutes});
  }
  return tr.t('orders.span.hours', <String, Object?>{
    'h': span.inHours,
    'n': span.inMinutes % 60,
  });
}

/// Since when the order waits for the store; `null`: its clock has stopped (it is cooked, on its way or finished).
/// The rule of the partner web's board: a new order from its creation, one in the kitchen from its acceptance (a
/// later pickup: from its kitchen's time). One that is not paid yet does not wait for the store.
DateTime? waitsSince(PartnerOrder o) => switch (o.status) {
  _ when o.awaitsPayment => null,
  OrderStatus.newOrder => o.createdAt,
  OrderStatus.accepted ||
  OrderStatus.preparing => _cooksSince(o, o.acceptedAt ?? o.createdAt),
  _ => null,
};

DateTime? _cooksSince(PartnerOrder o, DateTime? taken) {
  final DateTime? kitchen = o.pickup?.kitchenAt;
  return kitchen != null && (taken == null || kitchen.isAfter(taken))
      ? kitchen
      : taken;
}

/// "Keyinroq olib ketadi: 29.12 17:00" on the list's tile, which must read the same at any moment; `null`: for now.
String? laterPickupTileWord(AppL10n tr, PartnerOrder o) => o.pickup == null
    ? null
    : tr.t('orders.pickupLater', <String, Object?>{
        'time': o.pickup!.localTime,
      });

/// For when a later pickup is and, while it waits, when to start cooking, a line each; empty: an order for now.
List<String> laterPickupWords(AppL10n tr, PartnerOrder o, DateTime now) {
  final OrderPickup? p = o.pickup;
  if (p == null) return const <String>[];
  final DateTime? cook = p.kitchenAt;
  final bool waits =
      !p.started &&
      (o.status == OrderStatus.newOrder || o.status == OrderStatus.accepted);
  return <String>[
    tr.t('orders.pickupLater', <String, Object?>{
      'time': momentWord(p.at, now),
    }),
    if (waits && cook != null && cook.isAfter(now))
      tr.t('orders.pickupLater.cook', <String, Object?>{
        'time': momentWord(cook, now),
      }),
  ];
}

enum WaitTone { calm, warning, late }

/// The board's thresholds: a new order 5 and 10 minutes, the kitchen 20 and 40.
WaitTone waitTone(PartnerOrder o, Duration waited) {
  final (int warning, int late) = o.isNew ? (5, 10) : (20, 40);
  final int minutes = waited.inMinutes;
  return minutes >= late
      ? WaitTone.late
      : minutes >= warning
      ? WaitTone.warning
      : WaitTone.calm;
}

// --- failures -------------------------------------------------------------------------------------------------------

bool isOffline(PartnerException? e) => e?.failure == ApiFailure.network;

/// Why something could not be read.
String readErrorText(AppL10n tr, PartnerException e, {PartnerOrder? order}) =>
    switch (e.failure) {
      ApiFailure.network => tr.t('orders.error.network'),
      ApiFailure.server || ApiFailure.unexpected => tr.t('orders.error.server'),
      ApiFailure.rateLimited => tr.t('orders.error.often'),
      ApiFailure.unauthorized ||
      ApiFailure.sessionEnded => tr.t('orders.error.signedOut'),
      ApiFailure.refused => refusalText(tr, e, order: order),
    };

/// Why a change was not made, or that nobody knows whether it was. [order]: the one it was about, for its courier's name.
String changeErrorText(AppL10n tr, PartnerException e, {PartnerOrder? order}) {
  if (e.reason == PartnerRefusal.stale && e.data['preview'] != null) {
    return tr.t('orders.error.money');
  }
  if (e.reason == PartnerRefusal.stale) {
    return tr.t('orders.error.stale', <String, Object?>{
      'status': statusWord(
        tr,
        e.currentStatus ?? '',
        fallback: e.currentStatusLabel ?? '—',
        type: order?.type,
      ),
    });
  }
  // The request may have arrived: only a refusal is a "no"
  if (e.failure == ApiFailure.rateLimited) return tr.t('orders.error.often');
  if (e.isTransient) return tr.t('orders.error.unknown');
  return readErrorText(tr, e, order: order);
}

/// The server's "no" in the app's language when it knows the reason, else in the server's words.
String refusalText(AppL10n tr, PartnerException e, {PartnerOrder? order}) {
  if (e.reason == PartnerRefusal.cashLimit) {
    final String? text = _cashLimitText(tr, e, order?.courier);
    if (text != null) return text;
  }
  final String? key = switch (e.reason) {
    PartnerRefusal.forbidden => 'orders.error.forbidden',
    PartnerRefusal.notFound => 'orders.error.gone',
    PartnerRefusal.posOrder => 'orders.error.pos',
    PartnerRefusal.courierRequired => 'orders.error.courier',
    PartnerRefusal.busy => 'orders.error.busy',
    _ when e.statusCode == 404 => 'orders.error.gone',
    // The server says no more than "not allowed", in Uzbek
    _ when e.statusCode == 403 && e.reasonCode == null =>
      'orders.error.forbidden',
    _ => null,
  };
  if (key != null) return tr.t(key);
  return tr.reason(
    e.reasonCode,
    fallback: e.message.isEmpty ? tr.t('orders.error.refused') : e.message,
  );
}

/// Who pays in how much before the order goes out, and where: this app takes no money. `null`: the server did not say
/// how much.
String? _cashLimitText(AppL10n tr, PartnerException e, OrderCourier? courier) {
  // Whom the server would have chosen, and what that person owes, says nothing of the one who will be named
  if (e.assignFirst) return tr.t('orders.error.cashLimit.assign');
  final String? due = e.cashDue;
  if (!isSomeMoney(due) || Money.tryParse(due!) == null) return null;
  final String name = courier != null && courier.id == e.courierId
      ? courier.name.trim()
      : '';
  return tr.t(
    name.isEmpty ? 'orders.error.cashLimit' : 'orders.error.cashLimit.named',
    <String, Object?>{
      'due': moneyWord(tr, due),
      if (name.isNotEmpty) 'name': name,
    },
  );
}

/// The one result of "Qabul".
String acceptText(AppL10n tr, AcceptResult r) => switch (r.outcome) {
  AcceptOutcome.done => tr.t('orders.accept.done'),
  AcceptOutcome.byOther => tr.t('orders.accept.byOther', <String, Object?>{
    'name': r.by?.name ?? '—',
  }),
  AcceptOutcome.cancelled => tr.t('orders.accept.cancelled', <String, Object?>{
    'status': statusWord(tr, r.status ?? 'canceled'),
  }),
  AcceptOutcome.unknown => tr.t('orders.accept.unknown'),
  AcceptOutcome.refused =>
    r.error == null ? tr.t('orders.error.refused') : refusalText(tr, r.error!),
  AcceptOutcome.signedOut => tr.t('orders.error.signedOut'),
};

// --- the phone ------------------------------------------------------------------------------------------------------

/// A `tel:` link, or `null` when [phone] is no whole number: one the server masked can be read, never dialled.
Uri? telUri(String? phone) {
  final String value = (phone ?? '').replaceAll(RegExp(r'[\s\-.()]'), '');
  if (!RegExp(r'^\+?[0-9]{3,15}$').hasMatch(value)) return null;
  return Uri.parse('tel:$value');
}
