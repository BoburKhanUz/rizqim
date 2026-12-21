// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'by_actor.g.dart';

@JsonSerializable()
class ByActor {
  const ByActor({
    required this.actor,
    required this.label,
    required this.count,
    required this.lostRevenue,
  });

  factory ByActor.fromJson(Map<String, Object?> json) =>
      _$ByActorFromJson(json);

  final String actor;
  final String label;
  final int count;
  @JsonKey(name: 'lost_revenue')
  final String lostRevenue;

  Map<String, Object?> toJson() => _$ByActorToJson(this);
}
