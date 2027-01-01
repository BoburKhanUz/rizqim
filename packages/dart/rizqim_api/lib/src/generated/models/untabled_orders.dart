// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'waiter4.dart';

part 'untabled_orders.g.dart';

@JsonSerializable()
class UntabledOrders {
  const UntabledOrders({
    required this.uuid,
    required this.shortCode,
    required this.queueNumber,
    required this.status,
    required this.channel,
    required this.version,
    required this.openedAt,
    required this.openMinutes,
    required this.overdue,
    required this.billPrinted,
    required this.billRequested,
    required this.billRequestedAt,
    required this.guestsCount,
    required this.waiter,
    required this.totalPrice,
    required this.itemsCount,
    required this.unsentCount,
    required this.readyCount,
  });

  factory UntabledOrders.fromJson(Map<String, Object?> json) =>
      _$UntabledOrdersFromJson(json);

  final String uuid;
  @JsonKey(name: 'short_code')
  final String? shortCode;
  @JsonKey(name: 'queue_number')
  final int? queueNumber;
  final String status;
  final String channel;
  final int version;
  @JsonKey(name: 'opened_at')
  final String? openedAt;
  @JsonKey(name: 'open_minutes')
  final int openMinutes;
  final bool overdue;
  @JsonKey(name: 'bill_printed')
  final bool billPrinted;
  @JsonKey(name: 'bill_requested')
  final bool billRequested;
  @JsonKey(name: 'bill_requested_at')
  final String? billRequestedAt;
  @JsonKey(name: 'guests_count')
  final int? guestsCount;
  final Waiter4? waiter;
  @JsonKey(name: 'total_price')
  final String totalPrice;
  @JsonKey(name: 'items_count')
  final int itemsCount;
  @JsonKey(name: 'unsent_count')
  final int unsentCount;
  @JsonKey(name: 'ready_count')
  final int readyCount;

  Map<String, Object?> toJson() => _$UntabledOrdersToJson(this);
}
