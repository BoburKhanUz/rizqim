// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data53.dart';

part 'get_v1_dispatch_settings_response.g.dart';

@JsonSerializable()
class GetV1DispatchSettingsResponse {
  const GetV1DispatchSettingsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1DispatchSettingsResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1DispatchSettingsResponseFromJson(json);

  final bool success;
  final String message;
  final Data53 data;

  Map<String, Object?> toJson() => _$GetV1DispatchSettingsResponseToJson(this);
}
