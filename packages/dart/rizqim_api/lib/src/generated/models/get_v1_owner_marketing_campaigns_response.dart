// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data126.dart';

part 'get_v1_owner_marketing_campaigns_response.g.dart';

@JsonSerializable()
class GetV1OwnerMarketingCampaignsResponse {
  const GetV1OwnerMarketingCampaignsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerMarketingCampaignsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerMarketingCampaignsResponseFromJson(json);

  final bool success;
  final String message;
  final Data126 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerMarketingCampaignsResponseToJson(this);
}
