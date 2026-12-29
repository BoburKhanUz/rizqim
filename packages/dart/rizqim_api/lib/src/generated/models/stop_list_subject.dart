// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// What a branch stop-list entry switches off: a whole product, one of its variants, or a modifier. P6-55 / B9: or an ingredient (module ingredient_stoplist): every dish critically linked to it closes on the branch (MenuAvailability, OrderLineBuilder::stopList resolve it into products; App\Domain\Pos\Ingredients\IngredientStops).
///
@JsonEnum()
enum StopListSubject {
  @JsonValue('product')
  product('product'),
  @JsonValue('variant')
  variant('variant'),
  @JsonValue('modifier')
  modifier('modifier'),
  @JsonValue('ingredient')
  ingredient('ingredient'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StopListSubject(this.json);

  factory StopListSubject.fromJson(String json) =>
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
  static List<StopListSubject> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
