// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'branches5.g.dart';

@JsonSerializable()
class Branches5 {
  const Branches5({required this.id, required this.name});

  factory Branches5.fromJson(Map<String, Object?> json) =>
      _$Branches5FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$Branches5ToJson(this);
}
