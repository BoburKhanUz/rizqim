// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_fleet_courier_shift_end_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1FleetCourierShiftEndResponse _$PostV1FleetCourierShiftEndResponseFromJson(
  Map<String, dynamic> json,
) => PostV1FleetCourierShiftEndResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data65.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1FleetCourierShiftEndResponseToJson(
  PostV1FleetCourierShiftEndResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
