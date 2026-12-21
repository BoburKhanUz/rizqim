// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'role3.dart';

part 'data143.g.dart';

@JsonSerializable()
class Data143 {
  const Data143({
    required this.role,
    required this.permission,
    required this.allowed,
  });

  factory Data143.fromJson(Map<String, Object?> json) =>
      _$Data143FromJson(json);

  final Role3 role;
  final String permission;
  final bool allowed;

  Map<String, Object?> toJson() => _$Data143ToJson(this);
}
