// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_counts_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockCountsResponse _$PostV1OwnerStockCountsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerStockCountsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data262.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerStockCountsResponseToJson(
  PostV1OwnerStockCountsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
