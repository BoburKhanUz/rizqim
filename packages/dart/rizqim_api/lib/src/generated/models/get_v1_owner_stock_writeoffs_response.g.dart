// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_writeoffs_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockWriteoffsResponse _$GetV1OwnerStockWriteoffsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockWriteoffsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data280.fromJson(json['data'] as Map<String, dynamic>),
  meta: Meta6.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockWriteoffsResponseToJson(
  GetV1OwnerStockWriteoffsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
  'meta': instance.meta,
};
