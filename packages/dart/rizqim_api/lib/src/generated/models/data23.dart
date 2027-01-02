// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier.dart';
import 'shift.dart';
import 'ingest.dart';
import 'settings.dart';
import 'gps.dart';
import 'cash.dart';
import 'release2.dart';

part 'data23.g.dart';

@JsonSerializable()
class Data23 {
  const Data23({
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

  factory Data23.fromJson(Map<String, Object?> json) => _$Data23FromJson(json);

  final Courier courier;
  final Shift? shift;
  final Ingest? ingest;
  final Settings settings;
  final Gps? gps;
  final Cash? cash;
  final Release2 release;
  @JsonKey(name: 'server_time')
  final String serverTime;
  final String rev;

  Map<String, Object?> toJson() => _$Data23ToJson(this);
}
