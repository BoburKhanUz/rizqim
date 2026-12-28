// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_me_order_alert_subscriptions_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1MeOrderAlertSubscriptionsResponse
_$GetV1MeOrderAlertSubscriptionsResponseFromJson(Map<String, dynamic> json) =>
    GetV1MeOrderAlertSubscriptionsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data67.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1MeOrderAlertSubscriptionsResponseToJson(
  GetV1MeOrderAlertSubscriptionsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
