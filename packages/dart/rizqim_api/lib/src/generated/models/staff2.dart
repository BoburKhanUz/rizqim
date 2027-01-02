// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff2.g.dart';

@JsonSerializable()
class Staff2 {
  const Staff2({required this.self, required this.name, required this.phone});

  factory Staff2.fromJson(Map<String, Object?> json) => _$Staff2FromJson(json);

  final bool self;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Staff2ToJson(this);
}
