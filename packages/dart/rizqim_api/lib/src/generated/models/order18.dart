// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'order18.g.dart';

@JsonSerializable()
class Order18 {
  const Order18({
    required this.uuid,
    required this.status,
    required this.version,
    required this.closedAt,
  });

  factory Order18.fromJson(Map<String, Object?> json) =>
      _$Order18FromJson(json);

  final String uuid;
  final String status;
  final int version;
  @JsonKey(name: 'closed_at')
  final String? closedAt;

  Map<String, Object?> toJson() => _$Order18ToJson(this);
}
