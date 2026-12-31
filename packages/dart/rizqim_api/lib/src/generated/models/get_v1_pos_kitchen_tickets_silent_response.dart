// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data461.dart';

part 'get_v1_pos_kitchen_tickets_silent_response.g.dart';

@JsonSerializable()
class GetV1PosKitchenTicketsSilentResponse {
  const GetV1PosKitchenTicketsSilentResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1PosKitchenTicketsSilentResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1PosKitchenTicketsSilentResponseFromJson(json);

  final bool success;
  final String message;
  final Data461 data;

  Map<String, Object?> toJson() =>
      _$GetV1PosKitchenTicketsSilentResponseToJson(this);
}
