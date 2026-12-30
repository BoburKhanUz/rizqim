// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_branches_id_pause_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerBranchesIdPauseResponse _$PostV1OwnerBranchesIdPauseResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerBranchesIdPauseResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data116.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerBranchesIdPauseResponseToJson(
  PostV1OwnerBranchesIdPauseResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
