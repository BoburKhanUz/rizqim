// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'pickup_status.dart';

part 'data454.g.dart';

@JsonSerializable()
class Data454 {
  const Data454({
    required this.orderUuid,
    required this.number,
    required this.businessDate,
    required this.status,
    required this.channel,
    required this.orderStatus,
    required this.readyAt,
    required this.calledAt,
    required this.callCount,
    required this.handedAt,
    required this.openedAt,
    this.tillUnpaid,
  });

  factory Data454.fromJson(Map<String, Object?> json) =>
      _$Data454FromJson(json);

  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  final int number;
  @JsonKey(name: 'business_date')
  final String? businessDate;
  final PickupStatus? status;
  final String channel;
  @JsonKey(name: 'order_status')
  final String orderStatus;
  @JsonKey(name: 'ready_at')
  final String? readyAt;
  @JsonKey(name: 'called_at')
  final String? calledAt;
  @JsonKey(name: 'call_count')
  final int callCount;
  @JsonKey(name: 'handed_at')
  final String? handedAt;
  @JsonKey(name: 'opened_at')
  final String? openedAt;
  @JsonKey(name: 'till_unpaid')
  final bool? tillUnpaid;

  Map<String, Object?> toJson() => _$Data454ToJson(this);
}
