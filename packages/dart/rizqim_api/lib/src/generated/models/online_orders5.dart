// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'online_orders5.g.dart';

@JsonSerializable()
class OnlineOrders5 {
  const OnlineOrders5({
    required this.count,
    required this.amount,
    required this.cash,
  });

  factory OnlineOrders5.fromJson(Map<String, Object?> json) =>
      _$OnlineOrders5FromJson(json);

  final int count;
  final String amount;
  final String cash;

  Map<String, Object?> toJson() => _$OnlineOrders5ToJson(this);
}
