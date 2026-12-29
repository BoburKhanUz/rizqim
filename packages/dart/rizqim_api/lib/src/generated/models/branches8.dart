// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'branches8.g.dart';

@JsonSerializable()
class Branches8 {
  const Branches8({required this.id, required this.name});

  factory Branches8.fromJson(Map<String, Object?> json) =>
      _$Branches8FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$Branches8ToJson(this);
}
