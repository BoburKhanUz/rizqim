// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event9.dart';
import 'guests2.dart';
import 'stations11.dart';
import 'osh5.dart';
import 'warnings17.dart';

part 'data421.g.dart';

@JsonSerializable()
class Data421 {
  const Data421({
    required this.event,
    required this.guests,
    required this.stations,
    required this.osh,
    required this.warnings,
  });

  factory Data421.fromJson(Map<String, Object?> json) =>
      _$Data421FromJson(json);

  final Event9 event;
  final Guests2 guests;
  final List<Stations11> stations;
  final Osh5? osh;
  final List<Warnings17> warnings;

  Map<String, Object?> toJson() => _$Data421ToJson(this);
}
