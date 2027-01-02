// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_agents_places_uuid_give_up_request_body.g.dart';

@JsonSerializable()
class V1AgentsPlacesUuidGiveUpRequestBody {
  const V1AgentsPlacesUuidGiveUpRequestBody({required this.reason});

  factory V1AgentsPlacesUuidGiveUpRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1AgentsPlacesUuidGiveUpRequestBodyFromJson(json);

  final String reason;

  Map<String, Object?> toJson() =>
      _$V1AgentsPlacesUuidGiveUpRequestBodyToJson(this);
}
