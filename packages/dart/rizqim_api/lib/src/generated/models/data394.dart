// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'session2.dart';

part 'data394.g.dart';

@JsonSerializable()
class Data394 {
  const Data394({
    required this.session,
    required this.todayMinutes,
    required this.businessDate,
  });

  factory Data394.fromJson(Map<String, Object?> json) =>
      _$Data394FromJson(json);

  final Session2? session;
  @JsonKey(name: 'today_minutes')
  final int todayMinutes;
  @JsonKey(name: 'business_date')
  final String businessDate;

  Map<String, Object?> toJson() => _$Data394ToJson(this);
}
