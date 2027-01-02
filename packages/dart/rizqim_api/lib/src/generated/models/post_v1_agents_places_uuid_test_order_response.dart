// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data15.dart';

part 'post_v1_agents_places_uuid_test_order_response.g.dart';

@JsonSerializable()
class PostV1AgentsPlacesUuidTestOrderResponse {
  const PostV1AgentsPlacesUuidTestOrderResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AgentsPlacesUuidTestOrderResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1AgentsPlacesUuidTestOrderResponseFromJson(json);

  final bool success;
  final String message;
  final Data15 data;

  Map<String, Object?> toJson() =>
      _$PostV1AgentsPlacesUuidTestOrderResponseToJson(this);
}
