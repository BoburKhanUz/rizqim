// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_orders_preview_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OrdersPreviewResponse _$PostV1OrdersPreviewResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OrdersPreviewResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data106.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OrdersPreviewResponseToJson(
  PostV1OrdersPreviewResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
