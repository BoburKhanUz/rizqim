// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'branches11.g.dart';

@JsonSerializable()
class Branches11 {
  const Branches11({required this.id, required this.name});

  factory Branches11.fromJson(Map<String, Object?> json) =>
      _$Branches11FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$Branches11ToJson(this);
}
