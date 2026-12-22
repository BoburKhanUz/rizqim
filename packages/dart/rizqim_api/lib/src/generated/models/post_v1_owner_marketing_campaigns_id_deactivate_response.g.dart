// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_owner_marketing_campaigns_id_deactivate_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1OwnerMarketingCampaignsIdDeactivateResponse
_$PostV1OwnerMarketingCampaignsIdDeactivateResponseFromJson(
  Map<String, dynamic> json,
) => PostV1OwnerMarketingCampaignsIdDeactivateResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data129.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1OwnerMarketingCampaignsIdDeactivateResponseToJson(
  PostV1OwnerMarketingCampaignsIdDeactivateResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
