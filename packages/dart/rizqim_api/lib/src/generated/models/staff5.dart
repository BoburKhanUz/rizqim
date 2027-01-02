// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff5.g.dart';

@JsonSerializable()
class Staff5 {
  const Staff5({required this.self, required this.name, required this.phone});

  factory Staff5.fromJson(Map<String, Object?> json) => _$Staff5FromJson(json);

  final bool self;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Staff5ToJson(this);
}
