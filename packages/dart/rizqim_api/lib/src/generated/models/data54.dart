// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier2.dart';
import 'due_orders.dart';

part 'data54.g.dart';

@JsonSerializable()
class Data54 {
  const Data54({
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

  factory Data54.fromJson(Map<String, Object?> json) => _$Data54FromJson(json);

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

  Map<String, Object?> toJson() => _$Data54ToJson(this);
}
