// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data123.dart';

part 'post_v1_owner_costing_ingredients_prices_response.g.dart';

@JsonSerializable()
class PostV1OwnerCostingIngredientsPricesResponse {
  const PostV1OwnerCostingIngredientsPricesResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerCostingIngredientsPricesResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerCostingIngredientsPricesResponseFromJson(json);

  final bool success;
  final String message;
  final Data123 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerCostingIngredientsPricesResponseToJson(this);
}
