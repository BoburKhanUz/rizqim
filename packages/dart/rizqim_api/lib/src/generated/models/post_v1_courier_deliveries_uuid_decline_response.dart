// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'post_v1_courier_deliveries_uuid_decline_response.g.dart';

@JsonSerializable()
class PostV1CourierDeliveriesUuidDeclineResponse {
  const PostV1CourierDeliveriesUuidDeclineResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1CourierDeliveriesUuidDeclineResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1CourierDeliveriesUuidDeclineResponseFromJson(json);

  final bool success;
  final String message;
  final dynamic data;

  Map<String, Object?> toJson() =>
      _$PostV1CourierDeliveriesUuidDeclineResponseToJson(this);
}
