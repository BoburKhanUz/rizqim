// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'role3.dart';

part 'data215.g.dart';

@JsonSerializable()
class Data215 {
  const Data215({
    required this.role,
    required this.permission,
    required this.allowed,
  });

  factory Data215.fromJson(Map<String, Object?> json) =>
      _$Data215FromJson(json);

  final Role3 role;
  final String permission;
  final bool allowed;

  Map<String, Object?> toJson() => _$Data215ToJson(this);
}
