// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user_role.dart';

part 'data335.g.dart';

@JsonSerializable()
class Data335 {
  const Data335({
    required this.id,
    required this.name,
    required this.role,
    required this.branchId,
  });

  factory Data335.fromJson(Map<String, Object?> json) =>
      _$Data335FromJson(json);

  final int id;
  final String name;
  final UserRole role;
  @JsonKey(name: 'branch_id')
  final int? branchId;

  Map<String, Object?> toJson() => _$Data335ToJson(this);
}
