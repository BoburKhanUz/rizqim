// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff10.g.dart';

@JsonSerializable()
class Staff10 {
  const Staff10({required this.self, required this.name, required this.phone});

  factory Staff10.fromJson(Map<String, Object?> json) =>
      _$Staff10FromJson(json);

  final bool self;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Staff10ToJson(this);
}
