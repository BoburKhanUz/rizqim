// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data194.g.dart';

@JsonSerializable()
class Data194 {
  const Data194({required this.branchId, required this.ingredients});

  factory Data194.fromJson(Map<String, Object?> json) =>
      _$Data194FromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<String> ingredients;

  Map<String, Object?> toJson() => _$Data194ToJson(this);
}
