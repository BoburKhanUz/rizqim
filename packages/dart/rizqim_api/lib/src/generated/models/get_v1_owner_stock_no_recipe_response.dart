// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data272.dart';

part 'get_v1_owner_stock_no_recipe_response.g.dart';

@JsonSerializable()
class GetV1OwnerStockNoRecipeResponse {
  const GetV1OwnerStockNoRecipeResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerStockNoRecipeResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1OwnerStockNoRecipeResponseFromJson(json);

  final bool success;
  final String message;
  final Data272 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerStockNoRecipeResponseToJson(this);
}
