// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'session3.dart';

part 'data298.g.dart';

@JsonSerializable()
class Data298 {
  const Data298({
    required this.session,
    required this.todayMinutes,
    required this.businessDate,
  });

  factory Data298.fromJson(Map<String, Object?> json) =>
      _$Data298FromJson(json);

  final Session3? session;
  @JsonKey(name: 'today_minutes')
  final int todayMinutes;
  @JsonKey(name: 'business_date')
  final String businessDate;

  Map<String, Object?> toJson() => _$Data298ToJson(this);
}
