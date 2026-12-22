// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data127.dart';

part 'post_v1_owner_marketing_campaigns_response.g.dart';

@JsonSerializable()
class PostV1OwnerMarketingCampaignsResponse {
  const PostV1OwnerMarketingCampaignsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerMarketingCampaignsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerMarketingCampaignsResponseFromJson(json);

  final bool success;
  final String message;
  final Data127 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerMarketingCampaignsResponseToJson(this);
}
