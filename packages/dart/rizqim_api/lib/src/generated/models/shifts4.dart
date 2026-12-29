// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'opening_check.dart';

part 'shifts4.g.dart';

@JsonSerializable()
class Shifts4 {
  const Shifts4({
    required this.uuid,
    required this.branchId,
    required this.branchName,
    required this.deviceName,
    required this.zNumber,
    required this.status,
    required this.openedBy,
    required this.openedAt,
    required this.closedAt,
    required this.bills,
    required this.received,
    required this.refunded,
    required this.net,
    required this.openingCheck,
  });

  factory Shifts4.fromJson(Map<String, Object?> json) =>
      _$Shifts4FromJson(json);

  final String uuid;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'branch_name')
  final String? branchName;
  @JsonKey(name: 'device_name')
  final String? deviceName;
  @JsonKey(name: 'z_number')
  final int? zNumber;
  final String status;
  @JsonKey(name: 'opened_by')
  final String? openedBy;
  @JsonKey(name: 'opened_at')
  final String? openedAt;
  @JsonKey(name: 'closed_at')
  final String? closedAt;
  final int bills;
  final String received;
  final String refunded;
  final String net;
  @JsonKey(name: 'opening_check')
  final OpeningCheck? openingCheck;

  Map<String, Object?> toJson() => _$Shifts4ToJson(this);
}
