// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data23.g.dart';

@JsonSerializable()
class Data23 {
  const Data23({
    required this.available,
    required this.requested,
    required this.lat,
    required this.lng,
    required this.createdAt,
  });

  factory Data23.fromJson(Map<String, Object?> json) => _$Data23FromJson(json);

  final bool available;
  final bool requested;
  final String lat;
  final String lng;
  @JsonKey(name: 'created_at')
  final String? createdAt;

  Map<String, Object?> toJson() => _$Data23ToJson(this);
}
