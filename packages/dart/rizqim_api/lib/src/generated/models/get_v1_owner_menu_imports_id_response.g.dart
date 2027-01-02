// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_menu_imports_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerMenuImportsIdResponse _$GetV1OwnerMenuImportsIdResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerMenuImportsIdResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data247.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerMenuImportsIdResponseToJson(
  GetV1OwnerMenuImportsIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
