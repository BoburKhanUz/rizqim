// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data18.dart';

part 'get_v1_agents_today_response.g.dart';

@JsonSerializable()
class GetV1AgentsTodayResponse {
  const GetV1AgentsTodayResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1AgentsTodayResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1AgentsTodayResponseFromJson(json);

  final bool success;
  final String message;
  final Data18 data;

  Map<String, Object?> toJson() => _$GetV1AgentsTodayResponseToJson(this);
}
