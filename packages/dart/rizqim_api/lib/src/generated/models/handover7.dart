// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'handover_role.dart';

part 'handover7.g.dart';

@JsonSerializable()
class Handover7 {
  const Handover7({
    required this.role,
    required this.name,
    required this.phone,
  });

  factory Handover7.fromJson(Map<String, Object?> json) =>
      _$Handover7FromJson(json);

  final HandoverRole role;
  final String name;
  final String? phone;

  Map<String, Object?> toJson() => _$Handover7ToJson(this);
}
