// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_costing_recipes_import_osh_preview_request_body.g.dart';

@JsonSerializable()
class V1OwnerCostingRecipesImportOshPreviewRequestBody {
  const V1OwnerCostingRecipesImportOshPreviewRequestBody({
    required this.productId,
  });

  factory V1OwnerCostingRecipesImportOshPreviewRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerCostingRecipesImportOshPreviewRequestBodyFromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;

  Map<String, Object?> toJson() =>
      _$V1OwnerCostingRecipesImportOshPreviewRequestBodyToJson(this);
}
