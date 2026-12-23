// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'submitted_by9.g.dart';

@JsonSerializable()
class SubmittedBy9 {
  const SubmittedBy9({required this.id, required this.name});

  factory SubmittedBy9.fromJson(Map<String, Object?> json) =>
      _$SubmittedBy9FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$SubmittedBy9ToJson(this);
}
