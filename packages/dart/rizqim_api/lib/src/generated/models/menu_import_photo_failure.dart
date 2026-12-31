// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Why a photo of a menu gave no dishes.
/// | |.
/// |---|.
/// | `unreadable` <br/> The reader looked and says that no menu can be read on it: take it again |.
/// | `unavailable` <br/> Nobody read it: the service was away or refused, the answer was cut short, the time was over |.
@JsonEnum()
enum MenuImportPhotoFailure {
  @JsonValue('unreadable')
  unreadable('unreadable'),
  @JsonValue('unavailable')
  unavailable('unavailable'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const MenuImportPhotoFailure(this.json);

  factory MenuImportPhotoFailure.fromJson(String json) =>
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
  static List<MenuImportPhotoFailure> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
