// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'alerts5.dart';

part 'data518.g.dart';

@JsonSerializable()
class Data518 {
  const Data518({required this.alerts, required this.serverTime});

  factory Data518.fromJson(Map<String, Object?> json) =>
      _$Data518FromJson(json);

  final List<Alerts5> alerts;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data518ToJson(this);
}
