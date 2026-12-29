// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data188.g.dart';

@JsonSerializable()
class Data188 {
  const Data188({required this.branchId, required this.ingredients});

  factory Data188.fromJson(Map<String, Object?> json) =>
      _$Data188FromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<String> ingredients;

  Map<String, Object?> toJson() => _$Data188ToJson(this);
}
