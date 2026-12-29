// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'session2.dart';

part 'data409.g.dart';

@JsonSerializable()
class Data409 {
  const Data409({
    required this.session,
    required this.todayMinutes,
    required this.businessDate,
  });

  factory Data409.fromJson(Map<String, Object?> json) =>
      _$Data409FromJson(json);

  final Session2? session;
  @JsonKey(name: 'today_minutes')
  final int todayMinutes;
  @JsonKey(name: 'business_date')
  final String businessDate;

  Map<String, Object?> toJson() => _$Data409ToJson(this);
}
