// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// With cancel only: one of the delivery_failed_* reasons. Left out: the one that matches the delivery's fail reason.
@JsonEnum()
enum DispatchResolveFailureRequestCancelReason {
  @JsonValue('delivery_failed_absent')
  deliveryFailedAbsent('delivery_failed_absent'),
  @JsonValue('delivery_failed_refused')
  deliveryFailedRefused('delivery_failed_refused'),
  @JsonValue('delivery_failed_address')
  deliveryFailedAddress('delivery_failed_address'),

  /// The name has been replaced because it contains a keyword. Original name: `null`.
  @JsonValue(null)
  valueNull(null),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const DispatchResolveFailureRequestCancelReason(this.json);

  factory DispatchResolveFailureRequestCancelReason.fromJson(String? json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String? toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String?. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String?;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<DispatchResolveFailureRequestCancelReason> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
