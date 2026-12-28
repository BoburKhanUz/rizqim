// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (section 4 "Haq", 5.5): the courier's pay (courier_settings.pay_mode, copied to the delivery at pickup).
/// | |.
/// |---|.
/// | `none` <br/>  |.
/// | `per_delivery` <br/> pay_amount per delivered order, paid by the store |.
/// | `delivery_fee` <br/> The order's delivery fee is the courier's |.
@JsonEnum()
enum CourierPayMode {
  @JsonValue('none')
  none('none'),
  @JsonValue('per_delivery')
  perDelivery('per_delivery'),
  @JsonValue('delivery_fee')
  deliveryFee('delivery_fee'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CourierPayMode(this.json);

  factory CourierPayMode.fromJson(String json) =>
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
  static List<CourierPayMode> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
