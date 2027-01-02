// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff20.dart';

part 'data425.g.dart';

@JsonSerializable()
class Data425 {
  const Data425({required this.staff});

  factory Data425.fromJson(Map<String, Object?> json) =>
      _$Data425FromJson(json);

  final List<Staff20> staff;

  Map<String, Object?> toJson() => _$Data425ToJson(this);
}
