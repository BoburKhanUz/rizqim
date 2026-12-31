// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Why a line read from a paper is yellow: what was worked out or guessed about it, for a person to look at.
/// | |.
/// |---|.
/// | `corrected` <br/> A number was changed by hand on the paper: the handwritten one is taken |.
/// | `pack_from_price` <br/> How much a sack or a box holds was worked out from the last price |.
/// | `pack_differs` <br/> How much a sack holds is what this store said last time, and the last price speaks of another size |.
/// | `sum` <br/> The count times the price is not the paper's sum: the paper's sum is taken |.
/// | `price` <br/> More than 3 times, or less than a third of, the known price (the `price_jump` rule of a receipt) |.
/// | `first_price` <br/> An ingredient that never had a price, and a quantity the system worked out: nothing to compare with |.
/// | `repeated` <br/> It stands at the foot of the photo before too: photos of a long paper overlap |.
/// | `unsure` <br/> The reader is not sure of the ingredient, a digit or the unit; or part of the quantity's text says nothing to us |.
@JsonEnum()
enum StockLineMark {
  @JsonValue('corrected')
  corrected('corrected'),
  @JsonValue('pack_from_price')
  packFromPrice('pack_from_price'),
  @JsonValue('pack_differs')
  packDiffers('pack_differs'),
  @JsonValue('sum')
  sum('sum'),
  @JsonValue('price')
  price('price'),
  @JsonValue('first_price')
  firstPrice('first_price'),
  @JsonValue('repeated')
  repeated('repeated'),
  @JsonValue('unsure')
  unsure('unsure'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StockLineMark(this.json);

  factory StockLineMark.fromJson(String json) =>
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
  static List<StockLineMark> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
