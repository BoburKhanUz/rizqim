// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier10.dart';
import 'due_orders2.dart';

part 'data462.g.dart';

@JsonSerializable()
class Data462 {
  const Data462({
    required this.courier,
    required this.balance,
    required this.held,
    required this.limit,
    required this.limitOwn,
    required this.maxReceivable,
    required this.maxPayout,
    required this.dueOrders,
  });

  factory Data462.fromJson(Map<String, Object?> json) =>
      _$Data462FromJson(json);

  final Courier10 courier;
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

  Map<String, Object?> toJson() => _$Data462ToJson(this);
}
