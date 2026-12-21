// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_marketing_campaigns_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerMarketingCampaignsRequestBody
_$V1OwnerMarketingCampaignsRequestBodyFromJson(Map<String, dynamic> json) =>
    V1OwnerMarketingCampaignsRequestBody(
      name: json['name'] as String,
      channel: OwnerCampaignChannel.fromJson(json['channel'] as String),
      endsAt: json['ends_at'] == null
          ? null
          : DateTime.parse(json['ends_at'] as String),
    );

Map<String, dynamic> _$V1OwnerMarketingCampaignsRequestBodyToJson(
  V1OwnerMarketingCampaignsRequestBody instance,
) => <String, dynamic>{
  'name': instance.name,
  'channel': instance.channel,
  'ends_at': instance.endsAt?.toIso8601String(),
};
