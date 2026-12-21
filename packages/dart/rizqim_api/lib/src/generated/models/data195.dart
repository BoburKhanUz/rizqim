// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'summary3.dart';
import 'orders.dart';
import 'stations8.dart';
import 'products7.dart';
import 'hours2.dart';
import 'expo.dart';

part 'data195.g.dart';

@JsonSerializable()
class Data195 {
  const Data195({
    required this.branchId,
    required this.from,
    required this.to,
    required this.timezone,
    required this.dayStartsAt,
    required this.stationId,
    required this.summary,
    required this.orders,
    required this.stations,
    required this.products,
    required this.hours,
    required this.expo,
  });

  factory Data195.fromJson(Map<String, Object?> json) =>
      _$Data195FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String from;
  final String to;
  final String timezone;
  @JsonKey(name: 'day_starts_at')
  final String dayStartsAt;
  @JsonKey(name: 'station_id')
  final int? stationId;
  final Summary3 summary;
  final Orders orders;
  final List<Stations8> stations;
  final List<Products7> products;
  final List<Hours2> hours;
  final Expo? expo;

  Map<String, Object?> toJson() => _$Data195ToJson(this);
}
