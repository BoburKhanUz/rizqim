// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_imports_id_apply_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockImportsIdApplyResponse
_$PostV1OwnerStockImportsIdApplyResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerStockImportsIdApplyResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data358.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerStockImportsIdApplyResponseToJson(
  PostV1OwnerStockImportsIdApplyResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
