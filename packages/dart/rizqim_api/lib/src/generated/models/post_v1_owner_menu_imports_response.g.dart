// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_menu_imports_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerMenuImportsResponse _$PostV1OwnerMenuImportsResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerMenuImportsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data245.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerMenuImportsResponseToJson(
  PostV1OwnerMenuImportsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
