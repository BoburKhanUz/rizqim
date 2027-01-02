// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_menu_imports_id_apply_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerMenuImportsIdApplyResponse
_$PostV1OwnerMenuImportsIdApplyResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerMenuImportsIdApplyResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data249.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerMenuImportsIdApplyResponseToJson(
  PostV1OwnerMenuImportsIdApplyResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
