// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'dishes7.dart';

part 'stations11.g.dart';

@JsonSerializable()
class Stations11 {
  const Stations11({
    required this.stationId,
    required this.name,
    required this.dishes,
  });

  factory Stations11.fromJson(Map<String, Object?> json) =>
      _$Stations11FromJson(json);

  @JsonKey(name: 'station_id')
  final int? stationId;
  final String name;
  final List<Dishes7> dishes;

  Map<String, Object?> toJson() => _$Stations11ToJson(this);
}
