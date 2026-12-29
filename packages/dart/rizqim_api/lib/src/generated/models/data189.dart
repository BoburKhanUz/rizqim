// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data189.g.dart';

@JsonSerializable()
class Data189 {
  const Data189({required this.branchId, required this.ingredientId});

  factory Data189.fromJson(Map<String, Object?> json) =>
      _$Data189FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'ingredient_id')
  final int ingredientId;

  Map<String, Object?> toJson() => _$Data189ToJson(this);
}
