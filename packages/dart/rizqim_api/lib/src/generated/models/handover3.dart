// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'handover_role.dart';

part 'handover3.g.dart';

@JsonSerializable()
class Handover3 {
  const Handover3({
    required this.role,
    required this.name,
    required this.phone,
  });

  factory Handover3.fromJson(Map<String, Object?> json) =>
      _$Handover3FromJson(json);

  final HandoverRole role;
  final String name;
  final String? phone;

  Map<String, Object?> toJson() => _$Handover3ToJson(this);
}
