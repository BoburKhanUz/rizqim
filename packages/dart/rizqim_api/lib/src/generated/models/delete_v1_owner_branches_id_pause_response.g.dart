// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_owner_branches_id_pause_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1OwnerBranchesIdPauseResponse
_$DeleteV1OwnerBranchesIdPauseResponseFromJson(Map<String, dynamic> json) =>
    DeleteV1OwnerBranchesIdPauseResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data113.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$DeleteV1OwnerBranchesIdPauseResponseToJson(
  DeleteV1OwnerBranchesIdPauseResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
