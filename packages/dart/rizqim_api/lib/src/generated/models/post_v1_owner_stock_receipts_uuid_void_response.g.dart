// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_receipts_uuid_void_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockReceiptsUuidVoidResponse
_$PostV1OwnerStockReceiptsUuidVoidResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerStockReceiptsUuidVoidResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data266.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerStockReceiptsUuidVoidResponseToJson(
  PostV1OwnerStockReceiptsUuidVoidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
