// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_counts_uuid_post_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockCountsUuidPostResponse
_$PostV1OwnerStockCountsUuidPostResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerStockCountsUuidPostResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data266.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerStockCountsUuidPostResponseToJson(
  PostV1OwnerStockCountsUuidPostResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
