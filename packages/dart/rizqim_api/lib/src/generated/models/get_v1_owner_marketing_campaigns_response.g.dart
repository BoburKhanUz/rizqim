// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_marketing_campaigns_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerMarketingCampaignsResponse
_$GetV1OwnerMarketingCampaignsResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerMarketingCampaignsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data126.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerMarketingCampaignsResponseToJson(
  GetV1OwnerMarketingCampaignsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
