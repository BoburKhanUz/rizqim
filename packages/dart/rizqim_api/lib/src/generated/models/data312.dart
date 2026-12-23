// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff11.dart';

part 'data312.g.dart';

@JsonSerializable()
class Data312 {
  const Data312({required this.staff});

  factory Data312.fromJson(Map<String, Object?> json) =>
      _$Data312FromJson(json);

  final List<Staff11> staff;

  Map<String, Object?> toJson() => _$Data312ToJson(this);
}
