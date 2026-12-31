// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Why a price read from a photo is left empty for a person to type.
/// | |.
/// |---|.
/// | `unreadable` <br/> Not legible; or read, but hardly this size's price: a bare "2024", or "/kg" behind a size of another name |.
/// | `corrected` <br/> Corrected by hand, or two prices for one thing |.
/// | `zeros` <br/> Zeros too many or too few against its neighbours, or "25" on a photo that also writes prices in full |.
@JsonEnum()
enum MenuPriceDoubt {
  @JsonValue('unreadable')
  unreadable('unreadable'),
  @JsonValue('corrected')
  corrected('corrected'),
  @JsonValue('zeros')
  zeros('zeros'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const MenuPriceDoubt(this.json);

  factory MenuPriceDoubt.fromJson(String json) =>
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
  static List<MenuPriceDoubt> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
