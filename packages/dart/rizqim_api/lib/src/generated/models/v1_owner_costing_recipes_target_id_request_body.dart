// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines5.dart';

part 'v1_owner_costing_recipes_target_id_request_body.g.dart';

@JsonSerializable()
class V1OwnerCostingRecipesTargetIdRequestBody {
  const V1OwnerCostingRecipesTargetIdRequestBody({
    required this.expectedVersion,
    required this.lines,
    this.yieldQuantity,
    this.note,
  });

  factory V1OwnerCostingRecipesTargetIdRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerCostingRecipesTargetIdRequestBodyFromJson(json);

  /// The version_no this form was loaded with; 0: the target had no recipe
  @JsonKey(name: 'expected_version')
  final int expectedVersion;

  /// What the lines make, in `yield_unit`: 1 portion, 1 kg, 50 portions of a qozon (default 1)
  @JsonKey(name: 'yield_quantity')
  final num? yieldQuantity;
  final String? note;
  final List<Lines5> lines;

  Map<String, Object?> toJson() =>
      _$V1OwnerCostingRecipesTargetIdRequestBodyToJson(this);
}
