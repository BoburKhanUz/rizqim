// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store_format.dart';
import 'district2.dart';
import 'agent_place_step.dart';

part 'places.g.dart';

@JsonSerializable()
class Places {
  const Places({
    required this.uuid,
    required this.name,
    required this.kind,
    required this.kindLabel,
    required this.address,
    required this.district,
    required this.lat,
    required this.lng,
    required this.step,
    required this.stepLabel,
    required this.reservedUntil,
    required this.submittedAt,
    required this.returnedAt,
    required this.returnReason,
    required this.updatedAt,
    required this.contacted,
  });

  factory Places.fromJson(Map<String, Object?> json) => _$PlacesFromJson(json);

  final String uuid;
  final String name;
  final StoreFormat kind;
  @JsonKey(name: 'kind_label')
  final String kindLabel;
  final String? address;
  final District2? district;
  final num? lat;
  final num? lng;
  final AgentPlaceStep step;
  @JsonKey(name: 'step_label')
  final String stepLabel;
  @JsonKey(name: 'reserved_until')
  final String? reservedUntil;
  @JsonKey(name: 'submitted_at')
  final String? submittedAt;
  @JsonKey(name: 'returned_at')
  final String? returnedAt;
  @JsonKey(name: 'return_reason')
  final String? returnReason;
  @JsonKey(name: 'updated_at')
  final String? updatedAt;
  final bool contacted;

  Map<String, Object?> toJson() => _$PlacesToJson(this);
}
