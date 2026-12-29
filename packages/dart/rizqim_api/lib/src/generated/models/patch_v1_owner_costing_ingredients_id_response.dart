// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data129.dart';

part 'patch_v1_owner_costing_ingredients_id_response.g.dart';

@JsonSerializable()
class PatchV1OwnerCostingIngredientsIdResponse {
  const PatchV1OwnerCostingIngredientsIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PatchV1OwnerCostingIngredientsIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PatchV1OwnerCostingIngredientsIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data129 data;

  Map<String, Object?> toJson() =>
      _$PatchV1OwnerCostingIngredientsIdResponseToJson(this);
}
