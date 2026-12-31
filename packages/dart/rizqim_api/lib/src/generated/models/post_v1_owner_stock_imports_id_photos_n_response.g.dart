// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_stock_imports_id_photos_n_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerStockImportsIdPhotosNResponse
_$PostV1OwnerStockImportsIdPhotosNResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerStockImportsIdPhotosNResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data358.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerStockImportsIdPhotosNResponseToJson(
  PostV1OwnerStockImportsIdPhotosNResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
