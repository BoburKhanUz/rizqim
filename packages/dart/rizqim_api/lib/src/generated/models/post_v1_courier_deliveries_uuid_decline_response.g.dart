// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_courier_deliveries_uuid_decline_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1CourierDeliveriesUuidDeclineResponse
_$PostV1CourierDeliveriesUuidDeclineResponseFromJson(
  Map<String, dynamic> json,
) => PostV1CourierDeliveriesUuidDeclineResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: json['data'],
);

Map<String, dynamic> _$PostV1CourierDeliveriesUuidDeclineResponseToJson(
  PostV1CourierDeliveriesUuidDeclineResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
