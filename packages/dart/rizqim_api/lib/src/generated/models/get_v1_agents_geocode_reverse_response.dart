// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data.dart';

part 'get_v1_agents_geocode_reverse_response.g.dart';

@JsonSerializable()
class GetV1AgentsGeocodeReverseResponse {
  const GetV1AgentsGeocodeReverseResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1AgentsGeocodeReverseResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1AgentsGeocodeReverseResponseFromJson(json);

  final bool success;
  final String message;
  final Data data;

  Map<String, Object?> toJson() =>
      _$GetV1AgentsGeocodeReverseResponseToJson(this);
}
