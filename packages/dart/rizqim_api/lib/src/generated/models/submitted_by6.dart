// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'submitted_by6.g.dart';

@JsonSerializable()
class SubmittedBy6 {
  const SubmittedBy6({required this.id, required this.name});

  factory SubmittedBy6.fromJson(Map<String, Object?> json) =>
      _$SubmittedBy6FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$SubmittedBy6ToJson(this);
}
