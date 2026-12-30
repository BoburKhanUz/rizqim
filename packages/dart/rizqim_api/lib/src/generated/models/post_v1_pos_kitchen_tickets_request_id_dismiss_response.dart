// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data455.dart';

part 'post_v1_pos_kitchen_tickets_request_id_dismiss_response.g.dart';

@JsonSerializable()
class PostV1PosKitchenTicketsRequestIdDismissResponse {
  const PostV1PosKitchenTicketsRequestIdDismissResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosKitchenTicketsRequestIdDismissResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PosKitchenTicketsRequestIdDismissResponseFromJson(json);

  final bool success;
  final String message;
  final Data455 data;

  Map<String, Object?> toJson() =>
      _$PostV1PosKitchenTicketsRequestIdDismissResponseToJson(this);
}
