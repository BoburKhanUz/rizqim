// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_owner_menu_imports_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1OwnerMenuImportsIdResponse _$DeleteV1OwnerMenuImportsIdResponseFromJson(
  Map<String, dynamic> json,
) => DeleteV1OwnerMenuImportsIdResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data248.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$DeleteV1OwnerMenuImportsIdResponseToJson(
  DeleteV1OwnerMenuImportsIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
