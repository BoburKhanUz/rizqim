// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data130.dart';

part 'get_v1_owner_marketing_campaigns_id_report_response.g.dart';

@JsonSerializable()
class GetV1OwnerMarketingCampaignsIdReportResponse {
  const GetV1OwnerMarketingCampaignsIdReportResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerMarketingCampaignsIdReportResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerMarketingCampaignsIdReportResponseFromJson(json);

  final bool success;
  final String message;
  final Data130 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerMarketingCampaignsIdReportResponseToJson(this);
}
