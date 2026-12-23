// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_writeoffs_uuid_void_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockWriteoffsUuidVoidResponse
_$PostV1OwnerStockWriteoffsUuidVoidResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerStockWriteoffsUuidVoidResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data282.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerStockWriteoffsUuidVoidResponseToJson(
  PostV1OwnerStockWriteoffsUuidVoidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
