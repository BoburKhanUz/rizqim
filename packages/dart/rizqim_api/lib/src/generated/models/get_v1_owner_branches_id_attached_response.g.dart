// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_branches_id_attached_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerBranchesIdAttachedResponse
_$GetV1OwnerBranchesIdAttachedResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerBranchesIdAttachedResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data139.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerBranchesIdAttachedResponseToJson(
  GetV1OwnerBranchesIdAttachedResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
