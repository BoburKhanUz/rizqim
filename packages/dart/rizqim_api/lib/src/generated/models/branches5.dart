// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'branches5.g.dart';

@JsonSerializable()
class Branches5 {
  const Branches5({
    required this.branchId,
    required this.name,
    required this.bills,
    required this.received,
    required this.refunded,
    required this.net,
    required this.openShifts,
    required this.onlineOrders,
    required this.onlineRevenue,
  });

  factory Branches5.fromJson(Map<String, Object?> json) =>
      _$Branches5FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String name;
  final int bills;
  final String received;
  final String refunded;
  final String net;
  @JsonKey(name: 'open_shifts')
  final int openShifts;
  @JsonKey(name: 'online_orders')
  final int onlineOrders;
  @JsonKey(name: 'online_revenue')
  final String onlineRevenue;

  Map<String, Object?> toJson() => _$Branches5ToJson(this);
}
