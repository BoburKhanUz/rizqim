// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data146.dart';

part 'post_v1_owner_marketing_campaigns_id_deactivate_response.g.dart';

@JsonSerializable()
class PostV1OwnerMarketingCampaignsIdDeactivateResponse {
  const PostV1OwnerMarketingCampaignsIdDeactivateResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerMarketingCampaignsIdDeactivateResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerMarketingCampaignsIdDeactivateResponseFromJson(json);

  final bool success;
  final String message;
  final Data146 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerMarketingCampaignsIdDeactivateResponseToJson(this);
}
