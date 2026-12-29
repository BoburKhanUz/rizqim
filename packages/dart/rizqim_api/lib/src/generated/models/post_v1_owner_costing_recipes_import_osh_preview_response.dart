// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data138.dart';

part 'post_v1_owner_costing_recipes_import_osh_preview_response.g.dart';

@JsonSerializable()
class PostV1OwnerCostingRecipesImportOshPreviewResponse {
  const PostV1OwnerCostingRecipesImportOshPreviewResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerCostingRecipesImportOshPreviewResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerCostingRecipesImportOshPreviewResponseFromJson(json);

  final bool success;
  final String message;
  final Data138 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerCostingRecipesImportOshPreviewResponseToJson(this);
}
