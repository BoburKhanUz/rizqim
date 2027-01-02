// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff9.g.dart';

@JsonSerializable()
class Staff9 {
  const Staff9({required this.self, required this.name, required this.phone});

  factory Staff9.fromJson(Map<String, Object?> json) => _$Staff9FromJson(json);

  final bool self;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Staff9ToJson(this);
}
