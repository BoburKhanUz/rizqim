// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff10.dart';

part 'data369.g.dart';

@JsonSerializable()
class Data369 {
  const Data369({required this.staff});

  factory Data369.fromJson(Map<String, Object?> json) =>
      _$Data369FromJson(json);

  final List<Staff10> staff;

  Map<String, Object?> toJson() => _$Data369ToJson(this);
}
