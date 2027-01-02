// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_orders_uuid_tracking_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OrdersUuidTrackingResponse _$GetV1OrdersUuidTrackingResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OrdersUuidTrackingResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data108.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OrdersUuidTrackingResponseToJson(
  GetV1OrdersUuidTrackingResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
