// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'subscriptions3.dart';

part 'order_alert_subscriptions_request.g.dart';

/// PUT /me/order-alert-subscriptions: the whole list; what it leaves out goes back to the default of the role.
@JsonSerializable()
class OrderAlertSubscriptionsRequest {
  const OrderAlertSubscriptionsRequest({required this.subscriptions});

  factory OrderAlertSubscriptionsRequest.fromJson(Map<String, Object?> json) =>
      _$OrderAlertSubscriptionsRequestFromJson(json);

  /// Each branch at most once; may be empty.
  final List<Subscriptions3> subscriptions;

  Map<String, Object?> toJson() => _$OrderAlertSubscriptionsRequestToJson(this);
}
