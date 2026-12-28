// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:io';

import 'package:json_annotation/json_annotation.dart';

import 'file.dart';
import 'device12.dart';
import 'totals3.dart';
import 'results2.dart';
import 'skipped2.dart';
import 'warnings.dart';

part 'data242.g.dart';

@JsonSerializable()
class Data242 {
  const Data242({
    required this.serverTime,
    required this.complete,
    required this.stoppedReason,
    required this.file,
    required this.device,
    required this.totals,
    required this.results,
    required this.skipped,
    required this.warnings,
  });

  factory Data242.fromJson(Map<String, Object?> json) =>
      _$Data242FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;
  final bool complete;
  @JsonKey(name: 'stopped_reason')
  final String? stoppedReason;
  final File file;
  final Device12 device;
  final Totals3 totals;
  final List<Results2> results;
  final List<Skipped2> skipped;
  final List<Warnings> warnings;

  Map<String, Object?> toJson() => _$Data242ToJson(this);
}
