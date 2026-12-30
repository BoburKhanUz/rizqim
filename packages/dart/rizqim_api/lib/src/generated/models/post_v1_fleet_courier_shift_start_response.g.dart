// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_fleet_courier_shift_start_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1FleetCourierShiftStartResponse
_$PostV1FleetCourierShiftStartResponseFromJson(Map<String, dynamic> json) =>
    PostV1FleetCourierShiftStartResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data66.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1FleetCourierShiftStartResponseToJson(
  PostV1FleetCourierShiftStartResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
