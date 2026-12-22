// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_costing_recipes_import_osh_request_body.g.dart';

@JsonSerializable()
class V1OwnerCostingRecipesImportOshRequestBody {
  const V1OwnerCostingRecipesImportOshRequestBody({
    required this.productId,
    required this.expectedVersion,
    this.yieldQuantity,
  });

  factory V1OwnerCostingRecipesImportOshRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerCostingRecipesImportOshRequestBodyFromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'expected_version')
  final int expectedVersion;

  /// What the norms of 1 kg of rice make, in the dish's sale unit; omitted: the proposal's yield
  @JsonKey(name: 'yield_quantity')
  final num? yieldQuantity;

  Map<String, Object?> toJson() =>
      _$V1OwnerCostingRecipesImportOshRequestBodyToJson(this);
}
