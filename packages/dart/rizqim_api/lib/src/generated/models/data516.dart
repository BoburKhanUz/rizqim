// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'alerts5.dart';

part 'data516.g.dart';

@JsonSerializable()
class Data516 {
  const Data516({required this.alerts, required this.serverTime});

  factory Data516.fromJson(Map<String, Object?> json) =>
      _$Data516FromJson(json);

  final List<Alerts5> alerts;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data516ToJson(this);
}
