// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (5.2, 7.3): what staff decide about a sync issue (POST /dispatch/issues/{uuid}/resolve).
/// | |.
/// |---|.
/// | `mark_delivered` <br/> The order is still open: deliver it (an ordinary transition) |.
/// | `dismiss` <br/>  |.
/// | `cash_kept` <br/> A cancelled order was delivered and paid in cash: the store keeps the money |.
/// | `cash_returned` <br/> The same, and the money went back to the customer (K2: the courier holds nothing of the order any more, no entry) |.
/// | `cash_settled` <br/> K2: the courier settled with the store outside the system: they hold nothing of the order any more, no entry |.
@JsonEnum()
enum CourierIssueDecision {
  @JsonValue('mark_delivered')
  markDelivered('mark_delivered'),
  @JsonValue('dismiss')
  dismiss('dismiss'),
  @JsonValue('cash_kept')
  cashKept('cash_kept'),
  @JsonValue('cash_returned')
  cashReturned('cash_returned'),
  @JsonValue('cash_settled')
  cashSettled('cash_settled'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CourierIssueDecision(this.json);

  factory CourierIssueDecision.fromJson(String json) =>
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
  static List<CourierIssueDecision> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
