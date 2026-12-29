// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'modules.dart';

part 'data85.g.dart';

@JsonSerializable()
class Data85 {
  const Data85({
    required this.branchId,
    required this.modules,
    required this.plans,
  });

  factory Data85.fromJson(Map<String, Object?> json) => _$Data85FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final Modules modules;
  final List<List<dynamic>> plans;

  Map<String, Object?> toJson() => _$Data85ToJson(this);
}
