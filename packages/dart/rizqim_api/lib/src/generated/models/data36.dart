// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier2.dart';
import 'due_orders.dart';

part 'data36.g.dart';

@JsonSerializable()
class Data36 {
  const Data36({
    required this.courier,
    required this.balance,
    required this.held,
    required this.limit,
    required this.limitOwn,
    required this.maxReceivable,
    required this.maxPayout,
    required this.dueOrders,
    required this.lastReceivedAt,
  });

  factory Data36.fromJson(Map<String, Object?> json) => _$Data36FromJson(json);

  final Courier2 courier;
  final String balance;
  final String held;
  final String limit;
  @JsonKey(name: 'limit_own')
  final bool limitOwn;
  @JsonKey(name: 'max_receivable')
  final String maxReceivable;
  @JsonKey(name: 'max_payout')
  final String maxPayout;
  @JsonKey(name: 'due_orders')
  final List<DueOrders> dueOrders;
  @JsonKey(name: 'last_received_at')
  final String? lastReceivedAt;

  Map<String, Object?> toJson() => _$Data36ToJson(this);
}
