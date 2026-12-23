// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'cancelled_by9.g.dart';

@JsonSerializable()
class CancelledBy9 {
  const CancelledBy9({required this.id, required this.name});

  factory CancelledBy9.fromJson(Map<String, Object?> json) =>
      _$CancelledBy9FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$CancelledBy9ToJson(this);
}
