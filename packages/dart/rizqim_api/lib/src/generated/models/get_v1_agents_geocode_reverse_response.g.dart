// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_agents_geocode_reverse_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1AgentsGeocodeReverseResponse _$GetV1AgentsGeocodeReverseResponseFromJson(
  Map<String, dynamic> json,
) => GetV1AgentsGeocodeReverseResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1AgentsGeocodeReverseResponseToJson(
  GetV1AgentsGeocodeReverseResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
