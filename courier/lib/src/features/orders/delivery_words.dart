import 'dart:math' as math;

import 'package:courier_data/courier_data.dart';
import 'package:rizqim_core/rizqim_core.dart';

import '../../l10n/l10n.dart';
import '../../shell/wait.dart';

/// The language of numbers, money and dates.
RzLocale localeOf(AppL10n tr) => RzLocale.parse(tr.language.code);

String moneyText(AppL10n tr, String amount) =>
    Money.parse(amount).format(localeOf(tr));

/// What the courier sees as the state of [d]: not the server's word for it but what it means for them now.
String stateText(AppL10n tr, Delivery d) {
  if (d.isHandingOver) return tr.t('orders.state.giveAway');
  if (d.mustReturnFood) return tr.t('orders.state.bringBack');
  if (d.handover != null && d.flags.handoverPending) {
    return tr.t('orders.state.takeOver');
  }
  if (d.startsAgain) return tr.t('orders.state.accepted');
  return switch (d.state) {
    DeliveryState.offered => tr.t('orders.state.offered'),
    DeliveryState.accepted => tr.t('orders.state.accepted'),
    DeliveryState.pickedUp => tr.t('orders.state.pickedUp'),
    DeliveryState.atCustomer => tr.t('orders.state.atCustomer'),
    DeliveryState.failed =>
      d.times.returnedAt == null
          ? tr.t('orders.state.failed')
          : tr.t('orders.state.returned'),
    DeliveryState.delivered => tr.t('orders.state.delivered'),
    DeliveryState.canceled => tr.t('orders.state.canceled'),
    DeliveryState.released ||
    DeliveryState.unknown => tr.t('orders.state.unknown'),
  };
}

/// The order of the list: what must be done now is on top, what waits for somebody else is at the bottom.
int urgency(Delivery d) {
  if (d.mustReturnFood || d.isHandingOver) return 0;
  return switch (d.state) {
    DeliveryState.atCustomer => 1,
    DeliveryState.pickedUp => 2,
    DeliveryState.failed => d.times.returnedAt == null ? 3 : 5,
    DeliveryState.accepted => 4,
    _ => 6,
  };
}

/// From the branch to the customer, worked out on the phone (docs/PHASE7_PLAN.md 7.1): the straight line with a
/// quarter and a bit for the streets, at the speed of a town, rounded up to five minutes. `null`: a point is missing.
({double km, int minutes})? tripOf(Delivery d) {
  final double? aLat = d.pickup.lat;
  final double? aLng = d.pickup.lng;
  final double? bLat = d.dropoff?.lat;
  final double? bLng = d.dropoff?.lng;
  if (aLat == null || aLng == null || bLat == null || bLng == null) return null;
  double rad(double v) => v * math.pi / 180;
  final double h =
      math.pow(math.sin(rad(bLat - aLat) / 2), 2) +
      math.cos(rad(aLat)) *
          math.cos(rad(bLat)) *
          math.pow(math.sin(rad(bLng - aLng) / 2), 2);
  final double km = 2 * 6371 * math.asin(math.min(1, math.sqrt(h))) * 1.3;
  final int minutes = math.max(5, (km / 20 * 60 / 5).ceil() * 5);
  return (km: km, minutes: minutes);
}

String? tripText(AppL10n tr, Delivery d) {
  final ({double km, int minutes})? trip = tripOf(d);
  if (trip == null) return null;
  final String km = trip.km.toStringAsFixed(1);
  return tr.t('orders.trip', <String, Object?>{
    'km': tr.language == AppLanguage.en ? km : km.replaceFirst('.', ','),
    'minutes': trip.minutes,
  });
}

/// Entrance, floor and flat in one line; empty when none is known.
String doorText(AppL10n tr, DeliveryDropoff d) => <String>[
  if (d.entrance != null)
    tr.t('orders.door.entrance', <String, Object?>{'value': d.entrance}),
  if (d.floor != null)
    tr.t('orders.door.floor', <String, Object?>{'value': d.floor}),
  if (d.apartment != null)
    tr.t('orders.door.apartment', <String, Object?>{'value': d.apartment}),
].join(', ');

/// What the courier did, in the past tense ("Olib ketildi").
String actionText(AppL10n tr, QueuedAction a) => switch (a.type) {
  CourierOpType.pickedUp => tr.t('orders.action.pickedUp'),
  CourierOpType.arrived => tr.t('orders.action.arrived'),
  CourierOpType.delivered => tr.t('orders.action.delivered'),
  CourierOpType.failed => tr.t('orders.action.failed'),
  CourierOpType.returned => tr.t('orders.action.returned'),
  CourierOpType.unknown => tr.t('orders.action.unknown'),
};

/// "Pay at the till first", with the sum (`CourierStore.cashDue`).
String dueText(AppL10n tr, String due) =>
    tr.t('cash.due', <String, Object?>{'sum': moneyText(tr, due)});

/// "The price of the lost food was added to your account"; `null` where nothing was.
String? lostChargeText(AppL10n tr, Delivery d) => switch (d.foodLostCharged) {
  final String sum => tr.t('orders.lost.charged', <String, Object?>{
    'sum': moneyText(tr, sum),
  }),
  null => null,
};

/// Why the server refused [action], and what to do about it. [due]: what is due at the till now, when that is known
/// better than from the refusal.
String refusalText(AppL10n tr, QueuedAction action, {String? due}) {
  final ActionOutcome outcome = action.outcome!;
  final Map<String, Object?> data = outcome.data ?? const <String, Object?>{};
  final Object? wait = data['wait_s'];
  final Object? owed = due ?? data['due'];
  final Object? left = data['attempts_left'];
  final Object? said = data['message'];
  return switch (outcome.reason) {
    SyncRejectReason.waitRequired when wait is num => tr.t(
      'orders.issue.waitLeft',
      <String, Object?>{'time': waitLabel(Duration(seconds: wait.toInt()))},
    ),
    SyncRejectReason.cashLimit when owed != null => tr.t(
      'orders.issue.cashDue',
      <String, Object?>{'sum': moneyText(tr, '$owed')},
    ),
    SyncRejectReason.codeInvalid when left is num => tr.t(
      'orders.issue.codeLeft',
      <String, Object?>{'count': left.toInt()},
    ),
    // RIZQIM's courier at the counter: the server's plain sentence says why, and that the food stays there. After a
    // press without a connection the food is with them: the usual words
    SyncRejectReason.notAssigned
        when said is String && said.isNotEmpty && !action.offline =>
      tr.language == AppLanguage.uz
          ? said
          : tr.t(
              data['cause'] == 'payment_canceled'
                  ? 'orders.issue.unpaid'
                  : 'orders.issue.notYours',
            ),
    _ => tr.reason(outcome.reasonCode, fallback: tr.t('orders.issue.unknown')),
  };
}

/// A reason of a failed delivery by its code; one this version has no words for is "other".
String failReasonText(AppL10n tr, String code) => switch (code) {
  'absent' => tr.t('orders.fail.absent'),
  'refused' => tr.t('orders.fail.refused'),
  'wrong_address' => tr.t('orders.fail.wrongAddress'),
  _ => tr.t('orders.fail.other'),
};
