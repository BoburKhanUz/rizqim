// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'hours.g.dart';

@JsonSerializable()
class Hours {
  const Hours({
    required this.hour,
    required this.payments,
    required this.bills,
    required this.revenue,
    required this.onlineOrders,
    required this.onlineRevenue,
    required this.averagePerDay,
  });

  factory Hours.fromJson(Map<String, Object?> json) => _$HoursFromJson(json);

  final int hour;
  final int payments;
  final int bills;
  final String revenue;
  @JsonKey(name: 'online_orders')
  final int onlineOrders;
  @JsonKey(name: 'online_revenue')
  final String onlineRevenue;
  @JsonKey(name: 'average_per_day')
  final String averagePerDay;

  Map<String, Object?> toJson() => _$HoursToJson(this);
}
