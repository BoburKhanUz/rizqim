// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_receipts_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockReceiptsResponse _$PostV1OwnerStockReceiptsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerStockReceiptsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data264.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerStockReceiptsResponseToJson(
  PostV1OwnerStockReceiptsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
