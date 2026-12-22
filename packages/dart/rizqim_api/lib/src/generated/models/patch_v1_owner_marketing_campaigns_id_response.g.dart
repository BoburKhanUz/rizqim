// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'patch_v1_owner_marketing_campaigns_id_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PatchV1OwnerMarketingCampaignsIdResponse
_$PatchV1OwnerMarketingCampaignsIdResponseFromJson(Map<String, dynamic> json) =>
    PatchV1OwnerMarketingCampaignsIdResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data128.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PatchV1OwnerMarketingCampaignsIdResponseToJson(
  PatchV1OwnerMarketingCampaignsIdResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
