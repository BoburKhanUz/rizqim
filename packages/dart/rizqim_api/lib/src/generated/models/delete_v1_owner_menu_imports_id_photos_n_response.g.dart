// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_owner_menu_imports_id_photos_n_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1OwnerMenuImportsIdPhotosNResponse
_$DeleteV1OwnerMenuImportsIdPhotosNResponseFromJson(
  Map<String, dynamic> json,
) => DeleteV1OwnerMenuImportsIdPhotosNResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data233.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$DeleteV1OwnerMenuImportsIdPhotosNResponseToJson(
  DeleteV1OwnerMenuImportsIdPhotosNResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
