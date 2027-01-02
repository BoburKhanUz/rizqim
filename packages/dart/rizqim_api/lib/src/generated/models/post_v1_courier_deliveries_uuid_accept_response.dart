// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data20.dart';

part 'post_v1_courier_deliveries_uuid_accept_response.g.dart';

@JsonSerializable()
class PostV1CourierDeliveriesUuidAcceptResponse {
  const PostV1CourierDeliveriesUuidAcceptResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1CourierDeliveriesUuidAcceptResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1CourierDeliveriesUuidAcceptResponseFromJson(json);

  final bool success;
  final String message;
  final Data20 data;

  Map<String, Object?> toJson() =>
      _$PostV1CourierDeliveriesUuidAcceptResponseToJson(this);
}
