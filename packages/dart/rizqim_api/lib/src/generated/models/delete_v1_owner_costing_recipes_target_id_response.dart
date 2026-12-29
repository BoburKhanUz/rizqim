// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data137.dart';

part 'delete_v1_owner_costing_recipes_target_id_response.g.dart';

@JsonSerializable()
class DeleteV1OwnerCostingRecipesTargetIdResponse {
  const DeleteV1OwnerCostingRecipesTargetIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory DeleteV1OwnerCostingRecipesTargetIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$DeleteV1OwnerCostingRecipesTargetIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data137 data;

  Map<String, Object?> toJson() =>
      _$DeleteV1OwnerCostingRecipesTargetIdResponseToJson(this);
}
