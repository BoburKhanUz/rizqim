// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_staff_orders_uuid_cancel_preview_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1StaffOrdersUuidCancelPreviewResponse
_$GetV1StaffOrdersUuidCancelPreviewResponseFromJson(
  Map<String, dynamic> json,
) => GetV1StaffOrdersUuidCancelPreviewResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data535.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1StaffOrdersUuidCancelPreviewResponseToJson(
  GetV1StaffOrdersUuidCancelPreviewResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
