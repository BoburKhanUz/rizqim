// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data467.dart';

part 'get_v1_pos_kitchen_tickets_response.g.dart';

@JsonSerializable()
class GetV1PosKitchenTicketsResponse {
  const GetV1PosKitchenTicketsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1PosKitchenTicketsResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1PosKitchenTicketsResponseFromJson(json);

  final bool success;
  final String message;
  final Data467 data;

  Map<String, Object?> toJson() => _$GetV1PosKitchenTicketsResponseToJson(this);
}
