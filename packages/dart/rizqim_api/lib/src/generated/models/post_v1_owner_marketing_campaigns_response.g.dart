// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_marketing_campaigns_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerMarketingCampaignsResponse
_$PostV1OwnerMarketingCampaignsResponseFromJson(Map<String, dynamic> json) =>
    PostV1OwnerMarketingCampaignsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data126.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1OwnerMarketingCampaignsResponseToJson(
  PostV1OwnerMarketingCampaignsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
