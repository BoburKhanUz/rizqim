// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// fiscal_receipts.failure_kind: how the last attempt to register a receipt ended. The provider answered "no" (`refused`); no answer came, so the provider may hold it (`unanswered`); or it was never sent, for a reason of our own (`internal`: the original receipt is archived, the store is gone, it grew too old before its first send). null: nothing failed, or a receipt of before the column.
///
@JsonEnum()
enum FiscalFailureKind {
  @JsonValue('refused')
  refused('refused'),
  @JsonValue('unanswered')
  unanswered('unanswered'),
  @JsonValue('internal')
  internal('internal'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const FiscalFailureKind(this.json);

  factory FiscalFailureKind.fromJson(String json) =>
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
  static List<FiscalFailureKind> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
