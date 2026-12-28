// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'payment11.g.dart';

@JsonSerializable()
class Payment11 {
  const Payment11({
    required this.uuid,
    required this.tender,
    required this.amount,
    required this.status,
    required this.allocated,
    required this.billUuid,
    required this.shiftUuid,
    required this.lateSync,
    required this.remainder,
    required this.orderUuid,
    required this.orderStatus,
    required this.orderClosed,
  });

  factory Payment11.fromJson(Map<String, Object?> json) =>
      _$Payment11FromJson(json);

  final String uuid;
  final String tender;
  final String amount;
  final String status;
  final bool allocated;
  @JsonKey(name: 'bill_uuid')
  final String? billUuid;
  @JsonKey(name: 'shift_uuid')
  final String? shiftUuid;
  @JsonKey(name: 'late_sync')
  final bool lateSync;
  final bool remainder;
  @JsonKey(name: 'order_uuid')
  final String? orderUuid;
  @JsonKey(name: 'order_status')
  final String? orderStatus;
  @JsonKey(name: 'order_closed')
  final bool orderClosed;

  Map<String, Object?> toJson() => _$Payment11ToJson(this);
}
