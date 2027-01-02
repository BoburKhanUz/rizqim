// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'kinds2.g.dart';

@JsonSerializable()
class Kinds2 {
  const Kinds2({required this.value, required this.label});

  factory Kinds2.fromJson(Map<String, Object?> json) => _$Kinds2FromJson(json);

  final String value;
  final String label;

  Map<String, Object?> toJson() => _$Kinds2ToJson(this);
}
