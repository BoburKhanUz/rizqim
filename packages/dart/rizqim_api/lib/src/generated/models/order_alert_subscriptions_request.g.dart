// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order_alert_subscriptions_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OrderAlertSubscriptionsRequest _$OrderAlertSubscriptionsRequestFromJson(
  Map<String, dynamic> json,
) => OrderAlertSubscriptionsRequest(
  subscriptions: (json['subscriptions'] as List<dynamic>)
      .map((e) => Subscriptions3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$OrderAlertSubscriptionsRequestToJson(
  OrderAlertSubscriptionsRequest instance,
) => <String, dynamic>{'subscriptions': instance.subscriptions};
