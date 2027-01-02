// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_imports_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockImportsResponse _$PostV1OwnerStockImportsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerStockImportsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data372.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerStockImportsResponseToJson(
  PostV1OwnerStockImportsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
