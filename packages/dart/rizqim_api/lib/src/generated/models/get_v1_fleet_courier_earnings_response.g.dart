// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_fleet_courier_earnings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1FleetCourierEarningsResponse _$GetV1FleetCourierEarningsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1FleetCourierEarningsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data63.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1FleetCourierEarningsResponseToJson(
  GetV1FleetCourierEarningsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
