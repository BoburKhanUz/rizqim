// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'district9.g.dart';

@JsonSerializable()
class District9 {
  const District9({required this.id, required this.name});

  factory District9.fromJson(Map<String, Object?> json) =>
      _$District9FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$District9ToJson(this);
}
