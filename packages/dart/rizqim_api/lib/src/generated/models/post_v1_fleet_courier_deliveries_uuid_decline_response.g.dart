// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_fleet_courier_deliveries_uuid_decline_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1FleetCourierDeliveriesUuidDeclineResponse
_$PostV1FleetCourierDeliveriesUuidDeclineResponseFromJson(
  Map<String, dynamic> json,
) => PostV1FleetCourierDeliveriesUuidDeclineResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: json['data'],
);

Map<String, dynamic> _$PostV1FleetCourierDeliveriesUuidDeclineResponseToJson(
  PostV1FleetCourierDeliveriesUuidDeclineResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
