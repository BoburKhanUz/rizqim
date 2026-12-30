// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_fleet_courier_deliveries_uuid_accept_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1FleetCourierDeliveriesUuidAcceptResponse
_$PostV1FleetCourierDeliveriesUuidAcceptResponseFromJson(
  Map<String, dynamic> json,
) => PostV1FleetCourierDeliveriesUuidAcceptResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data62.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1FleetCourierDeliveriesUuidAcceptResponseToJson(
  PostV1FleetCourierDeliveriesUuidAcceptResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
