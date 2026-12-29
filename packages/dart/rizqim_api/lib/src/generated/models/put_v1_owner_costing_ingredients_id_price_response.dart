// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data131.dart';

part 'put_v1_owner_costing_ingredients_id_price_response.g.dart';

@JsonSerializable()
class PutV1OwnerCostingIngredientsIdPriceResponse {
  const PutV1OwnerCostingIngredientsIdPriceResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1OwnerCostingIngredientsIdPriceResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PutV1OwnerCostingIngredientsIdPriceResponseFromJson(json);

  final bool success;
  final String message;
  final Data131 data;

  Map<String, Object?> toJson() =>
      _$PutV1OwnerCostingIngredientsIdPriceResponseToJson(this);
}
