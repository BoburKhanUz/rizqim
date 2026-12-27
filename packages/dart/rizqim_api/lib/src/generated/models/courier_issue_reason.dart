// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (5.2, 5.3): why a row of courier_sync_issues was opened (`reason`; its `type` is the op that raised it, a CourierOpType). Each reason allows its own decisions (POST /dispatch/issues/{uuid}/resolve; any other is 422 `decision_not_allowed`). K2 adds `over_limit` and `lost_delivered`.
/// | |.
/// |---|.
/// | `too_old` <br/> A queued op older than 72 hours: the order is still open |.
/// | `not_assigned` <br/> An op of the courier the delivery was taken from (reassigned while offline): the order is still open |.
/// | `order_canceled` <br/> An op that arrived after the order was cancelled (it never leaves `canceled`); K2: the cash may be in hand |.
/// | `unpaid_online` <br/> An online order that was never paid was delivered: nothing is booked |.
/// | `code_mismatch` <br/> A wrong code, or none, sent offline in code mode: delivered and disputed (Z5) |.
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
