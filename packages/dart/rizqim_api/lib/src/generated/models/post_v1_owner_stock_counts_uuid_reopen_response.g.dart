// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_counts_uuid_reopen_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockCountsUuidReopenResponse
_$PostV1OwnerStockCountsUuidReopenResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerStockCountsUuidReopenResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data267.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerStockCountsUuidReopenResponseToJson(
  PostV1OwnerStockCountsUuidReopenResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
