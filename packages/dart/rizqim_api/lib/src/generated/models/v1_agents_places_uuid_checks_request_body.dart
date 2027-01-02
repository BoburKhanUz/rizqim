// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_agents_places_uuid_checks_request_body.g.dart';

@JsonSerializable()
class V1AgentsPlacesUuidChecksRequestBody {
  const V1AgentsPlacesUuidChecksRequestBody({required this.staffTrained});

  factory V1AgentsPlacesUuidChecksRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1AgentsPlacesUuidChecksRequestBodyFromJson(json);

  @JsonKey(name: 'staff_trained')
  final bool staffTrained;

  Map<String, Object?> toJson() =>
      _$V1AgentsPlacesUuidChecksRequestBodyToJson(this);
}
