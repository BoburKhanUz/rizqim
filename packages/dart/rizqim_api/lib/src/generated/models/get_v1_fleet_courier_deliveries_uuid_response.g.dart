// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_fleet_courier_deliveries_uuid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1FleetCourierDeliveriesUuidResponse
_$GetV1FleetCourierDeliveriesUuidResponseFromJson(Map<String, dynamic> json) =>
    GetV1FleetCourierDeliveriesUuidResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data80.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1FleetCourierDeliveriesUuidResponseToJson(
  GetV1FleetCourierDeliveriesUuidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
