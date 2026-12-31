// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'cancel_reason.dart';

part 'reasons2.g.dart';

@JsonSerializable()
class Reasons2 {
  const Reasons2({required this.value, required this.label});

  factory Reasons2.fromJson(Map<String, Object?> json) =>
      _$Reasons2FromJson(json);

  final CancelReason value;
  final String label;

  Map<String, Object?> toJson() => _$Reasons2ToJson(this);
}
