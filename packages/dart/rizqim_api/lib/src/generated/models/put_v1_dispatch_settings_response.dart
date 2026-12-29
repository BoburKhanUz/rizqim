// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data58.dart';

part 'put_v1_dispatch_settings_response.g.dart';

@JsonSerializable()
class PutV1DispatchSettingsResponse {
  const PutV1DispatchSettingsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1DispatchSettingsResponse.fromJson(Map<String, Object?> json) =>
      _$PutV1DispatchSettingsResponseFromJson(json);

  final bool success;
  final String message;
  final Data58 data;

  Map<String, Object?> toJson() => _$PutV1DispatchSettingsResponseToJson(this);
}
