// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff4.g.dart';

@JsonSerializable()
class Staff4 {
  const Staff4({required this.self, required this.name, required this.phone});

  factory Staff4.fromJson(Map<String, Object?> json) => _$Staff4FromJson(json);

  final bool self;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Staff4ToJson(this);
}
