// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_counts_uuid_submit_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockCountsUuidSubmitResponse
_$PostV1OwnerStockCountsUuidSubmitResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerStockCountsUuidSubmitResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data269.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerStockCountsUuidSubmitResponseToJson(
  PostV1OwnerStockCountsUuidSubmitResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
