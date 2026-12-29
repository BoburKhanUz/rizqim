// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'alerts5.dart';

part 'data500.g.dart';

@JsonSerializable()
class Data500 {
  const Data500({required this.alerts, required this.serverTime});

  factory Data500.fromJson(Map<String, Object?> json) =>
      _$Data500FromJson(json);

  final List<Alerts5> alerts;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data500ToJson(this);
}
