// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data167.g.dart';

@JsonSerializable()
class Data167 {
  const Data167({required this.branchId, required this.ingredients});

  factory Data167.fromJson(Map<String, Object?> json) =>
      _$Data167FromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<String> ingredients;

  Map<String, Object?> toJson() => _$Data167ToJson(this);
}
