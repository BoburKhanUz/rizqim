// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_counts_uuid_cancel_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockCountsUuidCancelResponse
_$PostV1OwnerStockCountsUuidCancelResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerStockCountsUuidCancelResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data264.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerStockCountsUuidCancelResponseToJson(
  PostV1OwnerStockCountsUuidCancelResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
