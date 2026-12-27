// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_me_deletion_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1MeDeletionRequestBody _$V1MeDeletionRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1MeDeletionRequestBody(
  code: json['code'] as String?,
  forfeitKeshbek: json['forfeit_keshbek'] as bool?,
);

Map<String, dynamic> _$V1MeDeletionRequestBodyToJson(
  V1MeDeletionRequestBody instance,
) => <String, dynamic>{
  'code': instance.code,
  'forfeit_keshbek': instance.forfeitKeshbek,
};
