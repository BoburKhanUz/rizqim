// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'post_v1_staff_alerts_id_mute_response.g.dart';

@JsonSerializable()
class PostV1StaffAlertsIdMuteResponse {
  const PostV1StaffAlertsIdMuteResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1StaffAlertsIdMuteResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1StaffAlertsIdMuteResponseFromJson(json);

  final bool success;
  final String message;
  final dynamic data;

  Map<String, Object?> toJson() =>
      _$PostV1StaffAlertsIdMuteResponseToJson(this);
}
