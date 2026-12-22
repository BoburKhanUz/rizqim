// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_costing_ingredients_prices_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerCostingIngredientsPricesRequestBody
_$V1OwnerCostingIngredientsPricesRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OwnerCostingIngredientsPricesRequestBody(
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$V1OwnerCostingIngredientsPricesRequestBodyToJson(
  V1OwnerCostingIngredientsPricesRequestBody instance,
) => <String, dynamic>{'prices': instance.prices};
