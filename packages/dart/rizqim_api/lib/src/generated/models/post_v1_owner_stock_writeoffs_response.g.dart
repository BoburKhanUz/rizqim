// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_writeoffs_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockWriteoffsResponse _$PostV1OwnerStockWriteoffsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerStockWriteoffsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data281.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerStockWriteoffsResponseToJson(
  PostV1OwnerStockWriteoffsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
