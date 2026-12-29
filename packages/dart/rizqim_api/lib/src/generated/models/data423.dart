// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data423.g.dart';

@JsonSerializable()
class Data423 {
  const Data423({
    required this.channel,
    required this.lastRemindedAt,
    required this.nextAllowedAt,
  });

  factory Data423.fromJson(Map<String, Object?> json) =>
      _$Data423FromJson(json);

  final String channel;
  @JsonKey(name: 'last_reminded_at')
  final String lastRemindedAt;
  @JsonKey(name: 'next_allowed_at')
  final String nextAllowedAt;

  Map<String, Object?> toJson() => _$Data423ToJson(this);
}
