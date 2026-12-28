// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_order_alerts_order_uuid_ack_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosOrderAlertsOrderUuidAckResponse
_$PostV1PosOrderAlertsOrderUuidAckResponseFromJson(Map<String, dynamic> json) =>
    PostV1PosOrderAlertsOrderUuidAckResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data431.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1PosOrderAlertsOrderUuidAckResponseToJson(
  PostV1PosOrderAlertsOrderUuidAckResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
