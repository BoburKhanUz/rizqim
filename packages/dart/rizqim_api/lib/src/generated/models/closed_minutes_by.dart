// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'closed_minutes_by.g.dart';

@JsonSerializable()
class ClosedMinutesBy {
  const ClosedMinutesBy({required this.owner, required this.platform});

  factory ClosedMinutesBy.fromJson(Map<String, Object?> json) =>
      _$ClosedMinutesByFromJson(json);

  final int owner;
  final int platform;

  Map<String, Object?> toJson() => _$ClosedMinutesByToJson(this);
}
