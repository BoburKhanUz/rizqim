// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'voided_by28.g.dart';

@JsonSerializable()
class VoidedBy28 {
  const VoidedBy28({required this.id, required this.name});

  factory VoidedBy28.fromJson(Map<String, Object?> json) =>
      _$VoidedBy28FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$VoidedBy28ToJson(this);
}
