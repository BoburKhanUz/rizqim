// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_dispatch_settings_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1DispatchSettingsResponse _$PutV1DispatchSettingsResponseFromJson(
  Map<String, dynamic> json,
) => PutV1DispatchSettingsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data45.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PutV1DispatchSettingsResponseToJson(
  PutV1DispatchSettingsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
