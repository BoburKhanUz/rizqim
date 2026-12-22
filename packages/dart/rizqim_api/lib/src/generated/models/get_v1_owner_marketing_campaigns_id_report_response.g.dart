// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_marketing_campaigns_id_report_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerMarketingCampaignsIdReportResponse
_$GetV1OwnerMarketingCampaignsIdReportResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerMarketingCampaignsIdReportResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data130.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerMarketingCampaignsIdReportResponseToJson(
  GetV1OwnerMarketingCampaignsIdReportResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
