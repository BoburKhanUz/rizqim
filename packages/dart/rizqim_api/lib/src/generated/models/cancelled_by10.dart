// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'cancelled_by10.g.dart';

@JsonSerializable()
class CancelledBy10 {
  const CancelledBy10({required this.id, required this.name});

  factory CancelledBy10.fromJson(Map<String, Object?> json) =>
      _$CancelledBy10FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$CancelledBy10ToJson(this);
}
