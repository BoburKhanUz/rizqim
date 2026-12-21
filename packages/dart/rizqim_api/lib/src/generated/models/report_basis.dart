// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// What a report figure is counted on (the `basis` of a response): the moment the order was placed, the moment a refund was decided, the moment money was taken at the till, or (T4 step 16, the Mini App funnel) the moment the server received the app's event. Reports never mix two bases in one figure.
///
@JsonEnum()
enum ReportBasis {
  @JsonValue('created_at')
  createdAt('created_at'),
  @JsonValue('decided_at')
  decidedAt('decided_at'),
  @JsonValue('paid_at')
  paidAt('paid_at'),
  @JsonValue('received_at')
  receivedAt('received_at'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const ReportBasis(this.json);

  factory ReportBasis.fromJson(String json) =>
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
  static List<ReportBasis> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
