// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data193.g.dart';

@JsonSerializable()
class Data193 {
  const Data193({required this.branchId, required this.ingredients});

  factory Data193.fromJson(Map<String, Object?> json) =>
      _$Data193FromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<String> ingredients;

  Map<String, Object?> toJson() => _$Data193ToJson(this);
}
