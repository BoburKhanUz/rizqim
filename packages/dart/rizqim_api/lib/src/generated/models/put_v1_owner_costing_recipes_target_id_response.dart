// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data169.dart';

part 'put_v1_owner_costing_recipes_target_id_response.g.dart';

@JsonSerializable()
class PutV1OwnerCostingRecipesTargetIdResponse {
  const PutV1OwnerCostingRecipesTargetIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1OwnerCostingRecipesTargetIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PutV1OwnerCostingRecipesTargetIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data169 data;

  Map<String, Object?> toJson() =>
      _$PutV1OwnerCostingRecipesTargetIdResponseToJson(this);
}
