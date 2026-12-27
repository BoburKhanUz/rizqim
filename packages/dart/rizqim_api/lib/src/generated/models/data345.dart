// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event9.dart';
import 'guests2.dart';
import 'stations9.dart';
import 'osh5.dart';
import 'warnings17.dart';

part 'data345.g.dart';

@JsonSerializable()
class Data345 {
  const Data345({
    required this.event,
    required this.guests,
    required this.stations,
    required this.osh,
    required this.warnings,
  });

  factory Data345.fromJson(Map<String, Object?> json) =>
      _$Data345FromJson(json);

  final Event9 event;
  final Guests2 guests;
  final List<Stations9> stations;
  final Osh5? osh;
  final List<Warnings17> warnings;

  Map<String, Object?> toJson() => _$Data345ToJson(this);
}
