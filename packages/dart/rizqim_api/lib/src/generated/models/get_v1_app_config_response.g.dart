// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_app_config_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1AppConfigResponse _$GetV1AppConfigResponseFromJson(
  Map<String, dynamic> json,
) => GetV1AppConfigResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data20.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1AppConfigResponseToJson(
  GetV1AppConfigResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
