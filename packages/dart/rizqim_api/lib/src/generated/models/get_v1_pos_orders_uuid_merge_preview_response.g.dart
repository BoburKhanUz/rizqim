// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_pos_orders_uuid_merge_preview_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PosOrdersUuidMergePreviewResponse
_$GetV1PosOrdersUuidMergePreviewResponseFromJson(Map<String, dynamic> json) =>
    GetV1PosOrdersUuidMergePreviewResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data497.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1PosOrdersUuidMergePreviewResponseToJson(
  GetV1PosOrdersUuidMergePreviewResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
