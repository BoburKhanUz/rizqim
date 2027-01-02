// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_agents_places_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1AgentsPlacesResponse _$GetV1AgentsPlacesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1AgentsPlacesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data3.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1AgentsPlacesResponseToJson(
  GetV1AgentsPlacesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
