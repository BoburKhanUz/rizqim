// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_batches_id_reopen_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerBatchesIdReopenResponse _$PostV1OwnerBatchesIdReopenResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerBatchesIdReopenResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data123.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerBatchesIdReopenResponseToJson(
  PostV1OwnerBatchesIdReopenResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
