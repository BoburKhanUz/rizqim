// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff11.g.dart';

@JsonSerializable()
class Staff11 {
  const Staff11({required this.id, required this.name, required this.role});

  factory Staff11.fromJson(Map<String, Object?> json) =>
      _$Staff11FromJson(json);

  final int id;
  final String name;
  final String role;

  Map<String, Object?> toJson() => _$Staff11ToJson(this);
}
