// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (7.2): `scope` of GET /courier/deliveries.
/// | |.
/// |---|.
/// | `active` <br/> Everything that is neither final nor released, and the cancelled ones whose food is still out (the default) |.
/// | `history` <br/> Final deliveries by the day they ended, newest first, without the customer and the address |.
@JsonEnum()
enum DeliveryScope {
  @JsonValue('active')
  active('active'),
  @JsonValue('history')
  history('history'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const DeliveryScope(this.json);

  factory DeliveryScope.fromJson(String json) =>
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
  static List<DeliveryScope> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
