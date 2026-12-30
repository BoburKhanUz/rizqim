// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'table35.g.dart';

@JsonSerializable()
class Table35 {
  const Table35({required this.id, required this.name, required this.kind});

  factory Table35.fromJson(Map<String, Object?> json) =>
      _$Table35FromJson(json);

  final int id;
  final String name;
  final String kind;

  Map<String, Object?> toJson() => _$Table35ToJson(this);
}
