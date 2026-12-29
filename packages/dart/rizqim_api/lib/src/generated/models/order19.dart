// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'order19.g.dart';

@JsonSerializable()
class Order19 {
  const Order19({
    required this.uuid,
    required this.status,
    required this.version,
    required this.closedAt,
  });

  factory Order19.fromJson(Map<String, Object?> json) =>
      _$Order19FromJson(json);

  final String uuid;
  final String status;
  final int version;
  @JsonKey(name: 'closed_at')
  final String? closedAt;

  Map<String, Object?> toJson() => _$Order19ToJson(this);
}
