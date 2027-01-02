// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff3.g.dart';

@JsonSerializable()
class Staff3 {
  const Staff3({this.self, this.name, this.phone});

  factory Staff3.fromJson(Map<String, Object?> json) => _$Staff3FromJson(json);

  final bool? self;
  final String? name;
  final String? phone;

  Map<String, Object?> toJson() => _$Staff3ToJson(this);
}
