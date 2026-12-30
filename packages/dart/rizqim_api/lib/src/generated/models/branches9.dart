// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'branches9.g.dart';

@JsonSerializable()
class Branches9 {
  const Branches9({required this.id, required this.name, required this.since});

  factory Branches9.fromJson(Map<String, Object?> json) =>
      _$Branches9FromJson(json);

  final int id;
  final String name;
  final String since;

  Map<String, Object?> toJson() => _$Branches9ToJson(this);
}
