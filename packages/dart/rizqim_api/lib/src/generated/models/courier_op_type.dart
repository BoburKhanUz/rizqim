// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (7.2, Z7, Z8): the delivery actions of POST /courier/sync, the only ones a phone queues offline.
///
@JsonEnum()
enum CourierOpType {
  @JsonValue('picked_up')
  pickedUp('picked_up'),
  @JsonValue('arrived')
  arrived('arrived'),
  @JsonValue('delivered')
  delivered('delivered'),
  @JsonValue('failed')
  failed('failed'),
  @JsonValue('returned')
  returned('returned'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CourierOpType(this.json);

  factory CourierOpType.fromJson(String json) =>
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
  static List<CourierOpType> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
