// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Why a line of a paper is left out of the receipt until a person says otherwise.
/// | |.
/// |---|.
/// | `return` <br/> The goods went back: a receipt only takes in |.
/// | `nothing` <br/> None of it came |.
/// | `free` <br/> It came and cost nothing: a gift, or a price nobody wrote |.
@JsonEnum()
enum StockLineOut {
  /// The name has been replaced because it contains a keyword. Original name: `return`.
  @JsonValue('return')
  valueReturn('return'),
  @JsonValue('nothing')
  nothing('nothing'),
  @JsonValue('free')
  free('free'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StockLineOut(this.json);

  factory StockLineOut.fromJson(String json) =>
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
  static List<StockLineOut> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
