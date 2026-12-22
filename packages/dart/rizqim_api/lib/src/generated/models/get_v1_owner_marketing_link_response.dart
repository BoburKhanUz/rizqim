// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data131.dart';

part 'get_v1_owner_marketing_link_response.g.dart';

@JsonSerializable()
class GetV1OwnerMarketingLinkResponse {
  const GetV1OwnerMarketingLinkResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerMarketingLinkResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1OwnerMarketingLinkResponseFromJson(json);

  final bool success;
  final String message;
  final Data131 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerMarketingLinkResponseToJson(this);
}
