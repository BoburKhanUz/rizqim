// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_me_order_alert_subscriptions_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1MeOrderAlertSubscriptionsResponse
_$PutV1MeOrderAlertSubscriptionsResponseFromJson(Map<String, dynamic> json) =>
    PutV1MeOrderAlertSubscriptionsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data67.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PutV1MeOrderAlertSubscriptionsResponseToJson(
  PutV1MeOrderAlertSubscriptionsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
