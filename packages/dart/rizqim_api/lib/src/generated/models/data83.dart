// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier8.dart';
import 'shift5.dart';
import 'settings2.dart';
import 'release3.dart';

part 'data83.g.dart';

@JsonSerializable()
class Data83 {
  const Data83({
    required this.courier,
    required this.shift,
    required this.ingest,
    required this.settings,
    required this.gps,
    required this.cash,
    required this.release,
    required this.serverTime,
    required this.rev,
  });

  factory Data83.fromJson(Map<String, Object?> json) => _$Data83FromJson(json);

  final Courier8 courier;
  final Shift5? shift;
  final dynamic ingest;
  final Settings2 settings;
  final dynamic gps;
  final dynamic cash;
  final Release3 release;
  @JsonKey(name: 'server_time')
  final String serverTime;
  final String? rev;

  Map<String, Object?> toJson() => _$Data83ToJson(this);
}
