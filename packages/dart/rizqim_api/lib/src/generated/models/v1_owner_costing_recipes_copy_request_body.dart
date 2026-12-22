// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'from.dart';
import 'to.dart';

part 'v1_owner_costing_recipes_copy_request_body.g.dart';

@JsonSerializable()
class V1OwnerCostingRecipesCopyRequestBody {
  const V1OwnerCostingRecipesCopyRequestBody({
    required this.from,
    required this.to,
    this.replace,
  });

  factory V1OwnerCostingRecipesCopyRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerCostingRecipesCopyRequestBodyFromJson(json);

  final From from;
  final List<To> to;
  final bool? replace;

  Map<String, Object?> toJson() =>
      _$V1OwnerCostingRecipesCopyRequestBodyToJson(this);
}
