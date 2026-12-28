// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (5.2 move 13): `handover.role` of a Delivery that was given to another courier on the way and is not confirmed yet: which side of the hand-over the person named in `handover` is.
/// | |.
/// |---|.
/// | `from` <br/> The food comes from them: what the new courier (and the staff) read |.
/// | `to` <br/> The food goes to them: what the former courier reads |.
@JsonEnum()
enum HandoverRole {
  @JsonValue('from')
  from('from'),
  @JsonValue('to')
  to('to'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const HandoverRole(this.json);

  factory HandoverRole.fromJson(String json) =>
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
  static List<HandoverRole> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
