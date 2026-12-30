// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'session2.dart';

part 'data425.g.dart';

@JsonSerializable()
class Data425 {
  const Data425({
    required this.session,
    required this.todayMinutes,
    required this.businessDate,
  });

  factory Data425.fromJson(Map<String, Object?> json) =>
      _$Data425FromJson(json);

  final Session2? session;
  @JsonKey(name: 'today_minutes')
  final int todayMinutes;
  @JsonKey(name: 'business_date')
  final String businessDate;

  Map<String, Object?> toJson() => _$Data425ToJson(this);
}
