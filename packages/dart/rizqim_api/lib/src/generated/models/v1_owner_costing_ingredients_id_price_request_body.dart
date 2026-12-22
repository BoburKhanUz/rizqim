// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_costing_ingredients_id_price_request_body.g.dart';

@JsonSerializable()
class V1OwnerCostingIngredientsIdPriceRequestBody {
  const V1OwnerCostingIngredientsIdPriceRequestBody({
    required this.price,
    this.note,
  });

  factory V1OwnerCostingIngredientsIdPriceRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerCostingIngredientsIdPriceRequestBodyFromJson(json);

  /// So'm per base unit, a decimal string: "95000" or "14000.5"
  final String price;
  final String? note;

  Map<String, Object?> toJson() =>
      _$V1OwnerCostingIngredientsIdPriceRequestBodyToJson(this);
}
