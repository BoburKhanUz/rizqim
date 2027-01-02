// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_menu_imports_id_photos_n_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerMenuImportsIdPhotosNResponse
_$PostV1OwnerMenuImportsIdPhotosNResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerMenuImportsIdPhotosNResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data250.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerMenuImportsIdPhotosNResponseToJson(
  PostV1OwnerMenuImportsIdPhotosNResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
