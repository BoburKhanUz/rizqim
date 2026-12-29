// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'voided_by27.g.dart';

@JsonSerializable()
class VoidedBy27 {
  const VoidedBy27({required this.id, required this.name});

  factory VoidedBy27.fromJson(Map<String, Object?> json) =>
      _$VoidedBy27FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$VoidedBy27ToJson(this);
}
