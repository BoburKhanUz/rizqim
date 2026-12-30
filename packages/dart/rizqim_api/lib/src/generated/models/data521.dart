// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'alerts5.dart';

part 'data521.g.dart';

@JsonSerializable()
class Data521 {
  const Data521({required this.alerts, required this.serverTime});

  factory Data521.fromJson(Map<String, Object?> json) =>
      _$Data521FromJson(json);

  final List<Alerts5> alerts;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data521ToJson(this);
}
