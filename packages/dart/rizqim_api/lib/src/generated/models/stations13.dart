// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'till3.dart';

part 'stations13.g.dart';

@JsonSerializable()
class Stations13 {
  const Stations13({
    required this.stationId,
    required this.name,
    required this.screen,
    required this.printer,
    required this.printerId,
    required this.till,
  });

  factory Stations13.fromJson(Map<String, Object?> json) =>
      _$Stations13FromJson(json);

  @JsonKey(name: 'station_id')
  final int? stationId;
  final String? name;
  final bool screen;
  final String? printer;
  @JsonKey(name: 'printer_id')
  final int? printerId;
  final Till3? till;

  Map<String, Object?> toJson() => _$Stations13ToJson(this);
}
