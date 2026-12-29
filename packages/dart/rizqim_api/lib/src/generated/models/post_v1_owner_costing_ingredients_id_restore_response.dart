// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data133.dart';

part 'post_v1_owner_costing_ingredients_id_restore_response.g.dart';

@JsonSerializable()
class PostV1OwnerCostingIngredientsIdRestoreResponse {
  const PostV1OwnerCostingIngredientsIdRestoreResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerCostingIngredientsIdRestoreResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerCostingIngredientsIdRestoreResponseFromJson(json);

  final bool success;
  final String message;
  final Data133 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerCostingIngredientsIdRestoreResponseToJson(this);
}
