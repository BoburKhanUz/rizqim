// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data17.dart';

part 'get_v1_agents_similar_response.g.dart';

@JsonSerializable()
class GetV1AgentsSimilarResponse {
  const GetV1AgentsSimilarResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1AgentsSimilarResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1AgentsSimilarResponseFromJson(json);

  final bool success;
  final String message;
  final Data17 data;

  Map<String, Object?> toJson() => _$GetV1AgentsSimilarResponseToJson(this);
}
