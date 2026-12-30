// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data62.dart';

part 'post_v1_fleet_courier_deliveries_uuid_accept_response.g.dart';

@JsonSerializable()
class PostV1FleetCourierDeliveriesUuidAcceptResponse {
  const PostV1FleetCourierDeliveriesUuidAcceptResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1FleetCourierDeliveriesUuidAcceptResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1FleetCourierDeliveriesUuidAcceptResponseFromJson(json);

  final bool success;
  final String message;
  final Data62 data;

  Map<String, Object?> toJson() =>
      _$PostV1FleetCourierDeliveriesUuidAcceptResponseToJson(this);
}
