// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'kinds2.dart';
import 'stations6.dart';

part 'data232.g.dart';

@JsonSerializable()
class Data232 {
  const Data232({required this.kinds, required this.stations});

  factory Data232.fromJson(Map<String, Object?> json) =>
      _$Data232FromJson(json);

  final List<Kinds2> kinds;
  final List<Stations6> stations;

  Map<String, Object?> toJson() => _$Data232ToJson(this);
}
