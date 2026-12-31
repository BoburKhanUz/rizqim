// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_menu_imports_open_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerMenuImportsOpenResponse _$GetV1OwnerMenuImportsOpenResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerMenuImportsOpenResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: json['data'] == null
      ? null
      : Data228.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerMenuImportsOpenResponseToJson(
  GetV1OwnerMenuImportsOpenResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
