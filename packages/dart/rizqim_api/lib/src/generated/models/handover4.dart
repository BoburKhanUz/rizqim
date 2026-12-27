// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'handover_role.dart';

part 'handover4.g.dart';

@JsonSerializable()
class Handover4 {
  const Handover4({
    required this.role,
    required this.name,
    required this.phone,
  });

  factory Handover4.fromJson(Map<String, Object?> json) =>
      _$Handover4FromJson(json);

  final HandoverRole role;
  final String name;
  final String? phone;

  Map<String, Object?> toJson() => _$Handover4ToJson(this);
}
