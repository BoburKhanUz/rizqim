// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'till2.dart';

part 'stations2.g.dart';

@JsonSerializable()
class Stations2 {
  const Stations2({
    required this.stationId,
    required this.name,
    required this.screen,
    required this.printer,
    required this.printerId,
    required this.till,
  });

  factory Stations2.fromJson(Map<String, Object?> json) =>
      _$Stations2FromJson(json);

  @JsonKey(name: 'station_id')
  final int? stationId;
  final String? name;
  final bool screen;
  final String? printer;
  @JsonKey(name: 'printer_id')
  final int? printerId;
  final Till2? till;

  Map<String, Object?> toJson() => _$Stations2ToJson(this);
}
