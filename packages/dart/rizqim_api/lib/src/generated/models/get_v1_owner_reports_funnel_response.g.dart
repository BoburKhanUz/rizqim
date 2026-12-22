// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_funnel_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsFunnelResponse _$GetV1OwnerReportsFunnelResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsFunnelResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data205.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsFunnelResponseToJson(
  GetV1OwnerReportsFunnelResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
