// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data111.g.dart';

@JsonSerializable()
class Data111 {
  const Data111({required this.branchId, required this.ingredients});

  factory Data111.fromJson(Map<String, Object?> json) =>
      _$Data111FromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<String> ingredients;

  Map<String, Object?> toJson() => _$Data111ToJson(this);
}
