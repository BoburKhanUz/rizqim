// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'weeks.g.dart';

@JsonSerializable()
class Weeks {
  const Weeks({
    required this.weekStart,
    required this.shown,
    required this.reason,
    required this.sessions,
    required this.addToCartSessions,
    required this.checkoutSessions,
    required this.orderSessions,
    required this.confirmedSessions,
    required this.deliveredSessions,
    required this.ordersWithoutSession,
  });

  factory Weeks.fromJson(Map<String, Object?> json) => _$WeeksFromJson(json);

  @JsonKey(name: 'week_start')
  final String weekStart;
  final bool shown;
  final String? reason;
  final int? sessions;
  @JsonKey(name: 'add_to_cart_sessions')
  final int? addToCartSessions;
  @JsonKey(name: 'checkout_sessions')
  final int? checkoutSessions;
  @JsonKey(name: 'order_sessions')
  final int? orderSessions;
  @JsonKey(name: 'confirmed_sessions')
  final int? confirmedSessions;
  @JsonKey(name: 'delivered_sessions')
  final int? deliveredSessions;
  @JsonKey(name: 'orders_without_session')
  final int? ordersWithoutSession;

  Map<String, Object?> toJson() => _$WeeksToJson(this);
}
