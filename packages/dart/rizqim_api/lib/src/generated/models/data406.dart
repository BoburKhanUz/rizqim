// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier7.dart';
import 'due_orders2.dart';

part 'data406.g.dart';

@JsonSerializable()
class Data406 {
  const Data406({
    required this.courier,
    required this.balance,
    required this.held,
    required this.limit,
    required this.limitOwn,
    required this.maxReceivable,
    required this.maxPayout,
    required this.dueOrders,
  });

  factory Data406.fromJson(Map<String, Object?> json) =>
      _$Data406FromJson(json);

  final Courier7 courier;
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
  final List<DueOrders2> dueOrders;

  Map<String, Object?> toJson() => _$Data406ToJson(this);
}
