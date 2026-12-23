// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'cancelled_by7.g.dart';

@JsonSerializable()
class CancelledBy7 {
  const CancelledBy7({required this.id, required this.name});

  factory CancelledBy7.fromJson(Map<String, Object?> json) =>
      _$CancelledBy7FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$CancelledBy7ToJson(this);
}
