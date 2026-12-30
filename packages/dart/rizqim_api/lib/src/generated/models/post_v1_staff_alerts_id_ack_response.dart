// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data538.dart';

part 'post_v1_staff_alerts_id_ack_response.g.dart';

@JsonSerializable()
class PostV1StaffAlertsIdAckResponse {
  const PostV1StaffAlertsIdAckResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1StaffAlertsIdAckResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1StaffAlertsIdAckResponseFromJson(json);

  final bool success;
  final String message;
  final Data538 data;

  Map<String, Object?> toJson() => _$PostV1StaffAlertsIdAckResponseToJson(this);
}
