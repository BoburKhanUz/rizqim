// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data139.dart';

part 'delete_v1_owner_costing_ingredients_id_response.g.dart';

@JsonSerializable()
class DeleteV1OwnerCostingIngredientsIdResponse {
  const DeleteV1OwnerCostingIngredientsIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory DeleteV1OwnerCostingIngredientsIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$DeleteV1OwnerCostingIngredientsIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data139 data;

  Map<String, Object?> toJson() =>
      _$DeleteV1OwnerCostingIngredientsIdResponseToJson(this);
}
