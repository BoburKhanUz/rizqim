// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Why a day's profit (or takings) differs from the day it is compared with: the `kind` of a reason of GET /owner/reports/day-story. Which facts each one carries: DayStory::REASON.
/// | |.
/// |---|.
/// | `sold_out` <br/> The dish ran out: off sale from `at` until the end of the day, and fewer were sold |.
/// | `not_on_sale` <br/> The dish was off sale the whole day, and fewer (none) were sold |.
/// | `dish_quantity` <br/> More or fewer of one dish were sold, in all channels |.
/// | `channel_orders` <br/> More or fewer orders came through one channel (`channel`), over all dishes |.
/// | `discount` <br/> More or less was given away as discounts |.
/// | `menu_price` <br/> The dish's menu price was changed between the two days |.
/// | `ingredient_price` <br/> An ingredient cost more or less per kg, litre or piece (mode `profit` only) |.
/// | `dish_cost` <br/> The dishes cost more or less to make, and it cannot be told by which ingredient (mode `profit` only) |.
@JsonEnum()
enum StoryReasonKind {
  @JsonValue('sold_out')
  soldOut('sold_out'),
  @JsonValue('not_on_sale')
  notOnSale('not_on_sale'),
  @JsonValue('dish_quantity')
  dishQuantity('dish_quantity'),
  @JsonValue('channel_orders')
  channelOrders('channel_orders'),
  @JsonValue('discount')
  discount('discount'),
  @JsonValue('menu_price')
  menuPrice('menu_price'),
  @JsonValue('ingredient_price')
  ingredientPrice('ingredient_price'),
  @JsonValue('dish_cost')
  dishCost('dish_cost'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StoryReasonKind(this.json);

  factory StoryReasonKind.fromJson(String json) =>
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
  static List<StoryReasonKind> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
