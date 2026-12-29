// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_staff_app_bootstrap_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1StaffAppBootstrapResponse _$GetV1StaffAppBootstrapResponseFromJson(
  Map<String, dynamic> json,
) => GetV1StaffAppBootstrapResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data505.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1StaffAppBootstrapResponseToJson(
  GetV1StaffAppBootstrapResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
