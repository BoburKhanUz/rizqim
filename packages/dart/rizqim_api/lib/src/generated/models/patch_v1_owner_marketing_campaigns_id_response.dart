// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data145.dart';

part 'patch_v1_owner_marketing_campaigns_id_response.g.dart';

@JsonSerializable()
class PatchV1OwnerMarketingCampaignsIdResponse {
  const PatchV1OwnerMarketingCampaignsIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PatchV1OwnerMarketingCampaignsIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PatchV1OwnerMarketingCampaignsIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data145 data;

  Map<String, Object?> toJson() =>
      _$PatchV1OwnerMarketingCampaignsIdResponseToJson(this);
}
