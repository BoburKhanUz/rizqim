// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_marketing_campaigns_id_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerMarketingCampaignsIdRequestBody
_$V1OwnerMarketingCampaignsIdRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerMarketingCampaignsIdRequestBody(
      name: json['name'] as String?,
      endsAt: json['ends_at'] == null
          ? null
          : DateTime.parse(json['ends_at'] as String),
    );

Map<String, dynamic> _$V1OwnerMarketingCampaignsIdRequestBodyToJson(
  V1OwnerMarketingCampaignsIdRequestBody instance,
) => <String, dynamic>{
  'name': instance.name,
  'ends_at': instance.endsAt?.toIso8601String(),
};
