// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'summary3.g.dart';

@JsonSerializable()
class Summary3 {
  const Summary3({
    required this.ordersCount,
    required this.canceledCount,
    required this.cancelRate,
    required this.lostRevenue,
  });

  factory Summary3.fromJson(Map<String, Object?> json) =>
      _$Summary3FromJson(json);

  @JsonKey(name: 'orders_count')
  final int ordersCount;
  @JsonKey(name: 'canceled_count')
  final int canceledCount;
  @JsonKey(name: 'cancel_rate')
  final String? cancelRate;
  @JsonKey(name: 'lost_revenue')
  final String lostRevenue;

  Map<String, Object?> toJson() => _$Summary3ToJson(this);
}
