// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data20.dart';

part 'get_v1_app_config_response.g.dart';

@JsonSerializable()
class GetV1AppConfigResponse {
  const GetV1AppConfigResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1AppConfigResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1AppConfigResponseFromJson(json);

  final bool success;
  final String message;
  final Data20 data;

  Map<String, Object?> toJson() => _$GetV1AppConfigResponseToJson(this);
}
