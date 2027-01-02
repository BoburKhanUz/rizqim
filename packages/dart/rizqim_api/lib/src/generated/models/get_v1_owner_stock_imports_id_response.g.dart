// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_imports_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockImportsIdResponse _$GetV1OwnerStockImportsIdResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockImportsIdResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data374.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockImportsIdResponseToJson(
  GetV1OwnerStockImportsIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
