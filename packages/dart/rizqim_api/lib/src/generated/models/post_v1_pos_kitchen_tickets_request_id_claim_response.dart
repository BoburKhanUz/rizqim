// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data455.dart';

part 'post_v1_pos_kitchen_tickets_request_id_claim_response.g.dart';

@JsonSerializable()
class PostV1PosKitchenTicketsRequestIdClaimResponse {
  const PostV1PosKitchenTicketsRequestIdClaimResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosKitchenTicketsRequestIdClaimResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PosKitchenTicketsRequestIdClaimResponseFromJson(json);

  final bool success;
  final String message;
  final Data455 data;

  Map<String, Object?> toJson() =>
      _$PostV1PosKitchenTicketsRequestIdClaimResponseToJson(this);
}
