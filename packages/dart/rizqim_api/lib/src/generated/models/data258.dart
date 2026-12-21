// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff10.dart';

part 'data258.g.dart';

@JsonSerializable()
class Data258 {
  const Data258({required this.staff});

  factory Data258.fromJson(Map<String, Object?> json) =>
      _$Data258FromJson(json);

  final List<Staff10> staff;

  Map<String, Object?> toJson() => _$Data258ToJson(this);
}
