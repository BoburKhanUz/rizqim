// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_branches_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsBranchesResponse _$GetV1OwnerReportsBranchesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsBranchesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data197.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsBranchesResponseToJson(
  GetV1OwnerReportsBranchesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
