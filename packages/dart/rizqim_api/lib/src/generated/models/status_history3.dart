// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'status_history3.g.dart';

@JsonSerializable()
class StatusHistory3 {
  const StatusHistory3({
    required this.fromStatus,
    required this.status,
    required this.createdAt,
  });

  factory StatusHistory3.fromJson(Map<String, Object?> json) =>
      _$StatusHistory3FromJson(json);

  @JsonKey(name: 'from_status')
  final String? fromStatus;
  final String status;
  @JsonKey(name: 'created_at')
  final String? createdAt;

  Map<String, Object?> toJson() => _$StatusHistory3ToJson(this);
}
