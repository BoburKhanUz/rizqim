// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_owner_stock_imports_id_photos_n_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1OwnerStockImportsIdPhotosNResponse
_$DeleteV1OwnerStockImportsIdPhotosNResponseFromJson(
  Map<String, dynamic> json,
) => DeleteV1OwnerStockImportsIdPhotosNResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data378.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$DeleteV1OwnerStockImportsIdPhotosNResponseToJson(
  DeleteV1OwnerStockImportsIdPhotosNResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
