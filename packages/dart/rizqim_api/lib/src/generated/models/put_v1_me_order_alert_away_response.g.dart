// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_me_order_alert_away_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1MeOrderAlertAwayResponse _$PutV1MeOrderAlertAwayResponseFromJson(
  Map<String, dynamic> json,
) => PutV1MeOrderAlertAwayResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data77.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PutV1MeOrderAlertAwayResponseToJson(
  PutV1MeOrderAlertAwayResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
