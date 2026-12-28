// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (7.2): why an op of POST /courier/sync was rejected (`results[].reason`, courier_ops.reason). A rejection is final for its op_id; the ones that may pass later (retriable()) make the app send a NEW op_id when the courier presses again.
/// | |.
/// |---|.
/// | `not_assigned` <br/> Another courier's delivery, or an op_id another courier has used |.
/// | `order_canceled` <br/>  |.
/// | `not_ready` <br/> `picked_up` with pickup_requires_ready on and the kitchen not finished |.
/// | `invalid_state` <br/>  |.
/// | `too_old` <br/> occurred_at older than courier.sync.max_age_hours (72) |.
/// | `cash_limit` <br/> `picked_up`, online only, K2: `data.due` is paid at the till first |.
/// | `confirmation_required` <br/> `delivered` in code mode without a code, online only (offline it is applied as `disputed`) |.
/// | `code_invalid` <br/> `delivered`, online only: `data.attempts_left` |.
/// | `code_locked` <br/> Five wrong codes, counted over sync and POST /orders/{uuid}/complete together |.
/// | `cash_required` <br/> `delivered` of a cash order without cash_collected: true |.
/// | `wait_required` <br/> `failed` before fail_wait_s, `returned` before fail_return_after_s: `data.wait_s` |.
@JsonEnum()
enum CourierSyncRejectReason {
  @JsonValue('not_assigned')
  notAssigned('not_assigned'),
  @JsonValue('order_canceled')
  orderCanceled('order_canceled'),
  @JsonValue('not_ready')
  notReady('not_ready'),
  @JsonValue('invalid_state')
  invalidState('invalid_state'),
  @JsonValue('too_old')
  tooOld('too_old'),
  @JsonValue('cash_limit')
  cashLimit('cash_limit'),
  @JsonValue('confirmation_required')
  confirmationRequired('confirmation_required'),
  @JsonValue('code_invalid')
  codeInvalid('code_invalid'),
  @JsonValue('code_locked')
  codeLocked('code_locked'),
  @JsonValue('cash_required')
  cashRequired('cash_required'),
  @JsonValue('wait_required')
  waitRequired('wait_required'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CourierSyncRejectReason(this.json);

  factory CourierSyncRejectReason.fromJson(String json) =>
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
  static List<CourierSyncRejectReason> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
