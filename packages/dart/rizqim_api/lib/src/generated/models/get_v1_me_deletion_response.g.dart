// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_me_deletion_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1MeDeletionResponse _$GetV1MeDeletionResponseFromJson(
  Map<String, dynamic> json,
) => GetV1MeDeletionResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data59.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1MeDeletionResponseToJson(
  GetV1MeDeletionResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
