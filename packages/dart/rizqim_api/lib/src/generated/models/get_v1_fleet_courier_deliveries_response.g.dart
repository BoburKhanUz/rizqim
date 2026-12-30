// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_fleet_courier_deliveries_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1FleetCourierDeliveriesResponse
_$GetV1FleetCourierDeliveriesResponseFromJson(Map<String, dynamic> json) =>
    GetV1FleetCourierDeliveriesResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data60.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1FleetCourierDeliveriesResponseToJson(
  GetV1FleetCourierDeliveriesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
