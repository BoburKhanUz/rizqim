// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines28.dart';

part 'writeoffs.g.dart';

@JsonSerializable()
class Writeoffs {
  const Writeoffs({
    required this.uuid,
    required this.occurredAt,
    required this.lines,
  });

  factory Writeoffs.fromJson(Map<String, Object?> json) =>
      _$WriteoffsFromJson(json);

  final String uuid;
  @JsonKey(name: 'occurred_at')
  final String occurredAt;
  final List<Lines28> lines;

  Map<String, Object?> toJson() => _$WriteoffsToJson(this);
}
