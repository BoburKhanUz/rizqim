// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'agent_similar_badge.dart';

part 'places2.g.dart';

@JsonSerializable()
class Places2 {
  const Places2({
    required this.name,
    required this.address,
    required this.badge,
    required this.until,
  });

  factory Places2.fromJson(Map<String, Object?> json) =>
      _$Places2FromJson(json);

  final String name;
  final String? address;
  final AgentSimilarBadge badge;
  final String? until;

  Map<String, Object?> toJson() => _$Places2ToJson(this);
}
