// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_owner_stock_imports_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1OwnerStockImportsIdResponse
_$DeleteV1OwnerStockImportsIdResponseFromJson(Map<String, dynamic> json) =>
    DeleteV1OwnerStockImportsIdResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data356.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$DeleteV1OwnerStockImportsIdResponseToJson(
  DeleteV1OwnerStockImportsIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
