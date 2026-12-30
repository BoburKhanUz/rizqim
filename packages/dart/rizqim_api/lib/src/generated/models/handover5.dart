// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'handover_role.dart';

part 'handover5.g.dart';

@JsonSerializable()
class Handover5 {
  const Handover5({
    required this.role,
    required this.name,
    required this.phone,
  });

  factory Handover5.fromJson(Map<String, Object?> json) =>
      _$Handover5FromJson(json);

  final HandoverRole role;
  final String name;
  final String? phone;

  Map<String, Object?> toJson() => _$Handover5ToJson(this);
}
