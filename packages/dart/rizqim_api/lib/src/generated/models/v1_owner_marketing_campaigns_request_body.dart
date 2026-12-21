// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'owner_campaign_channel.dart';

part 'v1_owner_marketing_campaigns_request_body.g.dart';

@JsonSerializable()
class V1OwnerMarketingCampaignsRequestBody {
  const V1OwnerMarketingCampaignsRequestBody({
    required this.name,
    required this.channel,
    this.endsAt,
  });

  factory V1OwnerMarketingCampaignsRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerMarketingCampaignsRequestBodyFromJson(json);

  final String name;
  final OwnerCampaignChannel channel;
  @JsonKey(name: 'ends_at')
  final DateTime? endsAt;

  Map<String, Object?> toJson() =>
      _$V1OwnerMarketingCampaignsRequestBodyToJson(this);
}
