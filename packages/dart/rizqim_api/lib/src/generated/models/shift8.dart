// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'shift8.g.dart';

@JsonSerializable()
class Shift8 {
  const Shift8({
    required this.uuid,
    required this.status,
    required this.businessDate,
    required this.openedAt,
    required this.openedBy,
    required this.openingCash,
    required this.deviceId,
  });

  factory Shift8.fromJson(Map<String, Object?> json) => _$Shift8FromJson(json);

  final String uuid;
  final String status;
  @JsonKey(name: 'business_date')
  final String businessDate;
  @JsonKey(name: 'opened_at')
  final String openedAt;
  @JsonKey(name: 'opened_by')
  final int? openedBy;
  @JsonKey(name: 'opening_cash')
  final String openingCash;
  @JsonKey(name: 'device_id')
  final String deviceId;

  Map<String, Object?> toJson() => _$Shift8ToJson(this);
}
