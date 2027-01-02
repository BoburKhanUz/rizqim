// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_stock_imports_open_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerStockImportsOpenResponse _$GetV1OwnerStockImportsOpenResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerStockImportsOpenResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: json['data'] == null
      ? null
      : Data355.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerStockImportsOpenResponseToJson(
  GetV1OwnerStockImportsOpenResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
