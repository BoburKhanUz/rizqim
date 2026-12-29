// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data120.dart';

part 'get_v1_owner_costing_ingredients_response.g.dart';

@JsonSerializable()
class GetV1OwnerCostingIngredientsResponse {
  const GetV1OwnerCostingIngredientsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerCostingIngredientsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerCostingIngredientsResponseFromJson(json);

  final bool success;
  final String message;
  final Data120 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerCostingIngredientsResponseToJson(this);
}
