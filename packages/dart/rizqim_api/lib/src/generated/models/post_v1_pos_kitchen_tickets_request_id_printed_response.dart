// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data490.dart';

part 'post_v1_pos_kitchen_tickets_request_id_printed_response.g.dart';

@JsonSerializable()
class PostV1PosKitchenTicketsRequestIdPrintedResponse {
  const PostV1PosKitchenTicketsRequestIdPrintedResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosKitchenTicketsRequestIdPrintedResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PosKitchenTicketsRequestIdPrintedResponseFromJson(json);

  final bool success;
  final String message;
  final Data490 data;

  Map<String, Object?> toJson() =>
      _$PostV1PosKitchenTicketsRequestIdPrintedResponseToJson(this);
}
