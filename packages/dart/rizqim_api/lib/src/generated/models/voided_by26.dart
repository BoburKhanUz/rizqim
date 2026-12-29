// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'voided_by26.g.dart';

@JsonSerializable()
class VoidedBy26 {
  const VoidedBy26({required this.id, required this.name});

  factory VoidedBy26.fromJson(Map<String, Object?> json) =>
      _$VoidedBy26FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$VoidedBy26ToJson(this);
}
