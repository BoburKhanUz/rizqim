// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_fleet_courier_me_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1FleetCourierMeResponse _$GetV1FleetCourierMeResponseFromJson(
  Map<String, dynamic> json,
) => GetV1FleetCourierMeResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data65.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1FleetCourierMeResponseToJson(
  GetV1FleetCourierMeResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
