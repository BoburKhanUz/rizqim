// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// What an import of a menu from photos looks like to the restaurant. The first three are worked out from its photos (App\Models\MenuImport::status), the last two are stored.
///
@JsonEnum()
enum MenuImportStatus {
  @JsonValue('reading')
  reading('reading'),
  @JsonValue('ready')
  ready('ready'),
  @JsonValue('failed')
  failed('failed'),
  @JsonValue('applied')
  applied('applied'),
  @JsonValue('discarded')
  discarded('discarded'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const MenuImportStatus(this.json);

  factory MenuImportStatus.fromJson(String json) =>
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
  static List<MenuImportStatus> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
