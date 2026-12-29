// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_dispatch_settings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1DispatchSettingsResponse _$GetV1DispatchSettingsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1DispatchSettingsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data56.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1DispatchSettingsResponseToJson(
  GetV1DispatchSettingsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
