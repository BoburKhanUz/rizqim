// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (5.2, 5.3): why a row of courier_sync_issues was opened (`reason`; its `type` is the op that raised it, a CourierOpType). Each reason allows its own decisions (POST /dispatch/issues/{uuid}/resolve; any other is 422 `decision_not_allowed`). The last three are K2's (the courier's cash): the book opens them itself, with no op behind them (`type` is then the step they are about: picked_up for `over_limit`, delivered for `cash_unsettled`).
/// | |.
/// |---|.
/// | `too_old` <br/> A queued op older than 72 hours: the order is still open |.
/// | `not_assigned` <br/> An op of the courier the delivery was taken from (reassigned while offline): the order is still open |.
/// | `order_canceled` <br/> An op that arrived after the order was cancelled (it never leaves `canceled`); K2: the cash may be in hand |.
/// | `unpaid_online` <br/> An online order that was never paid was delivered: nothing is booked |.
/// | `code_mismatch` <br/> A wrong code, or none, sent offline in code mode: delivered and disputed (Z5) |.
/// | `over_limit` <br/> K2: food left the store (offline, or in a step nobody told us of) with the courier above their cash limit |.
/// | `cash_unsettled` <br/> K2: the order ended, or was taken from the courier who had the food, while the courier app was off: a person says what became of it. `cash_kept` only where the order ended so (StaffIssues::decisions) |.
/// | `lost_then_delivered` <br/> K2: the food was written off as lost, and the courier's `delivered` came after it |.
@JsonEnum()
enum CourierIssueReason {
  @JsonValue('too_old')
  tooOld('too_old'),
  @JsonValue('not_assigned')
  notAssigned('not_assigned'),
  @JsonValue('order_canceled')
  orderCanceled('order_canceled'),
  @JsonValue('unpaid_online')
  unpaidOnline('unpaid_online'),
  @JsonValue('code_mismatch')
  codeMismatch('code_mismatch'),
  @JsonValue('over_limit')
  overLimit('over_limit'),
  @JsonValue('cash_unsettled')
  cashUnsettled('cash_unsettled'),
  @JsonValue('lost_then_delivered')
  lostThenDelivered('lost_then_delivered'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CourierIssueReason(this.json);

  factory CourierIssueReason.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<CourierIssueReason> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
